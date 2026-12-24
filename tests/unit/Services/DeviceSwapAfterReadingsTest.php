<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BillService;
use Energietracker\Services\IngestService;
use Energietracker\Services\MeterService;
use Energietracker\Services\ReadingCheckService;
use Energietracker\Services\RecordChanges;
use Energietracker\Services\Rights\BillChecks;
use Energietracker\Services\RightsService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.0 (#111, L-Z111) — Zählertausch nach vorhandenen Ablesungen.
 *
 * Erfundener Wasserzähler: Gerät A seit 2020 (Anfang 1.000 m³), Tausch am 08.06.2021, Endstand A 1.118 m³, Gerät B
 * beginnt bei 0. Stände 2021: 01.01. 1.050, 01.03. 1.080, 20.05. 1.116, 01.07. 5, 01.09. 20.
 *
 * Regel (MeterService::deviceFor): Ein Tag gehört dem Gerät, das an ihm eingebaut ist, der Tauschtag dem neuen. Ein
 * Stand AM Tauschtag gehört dem alten Gerät, wenn er näher an dessen Endstand liegt als am Anfangsstand des neuen
 * (der Endstand am Tauschtag abgelesen ist übliche Praxis), sonst und bei Gleichstand dem neuen.
 *
 * Handrechnung (m³):
 * - 01.03.→20.05.: 36 in 80 Tagen = 0,45/Tag, Mai 1.–19. = 8,55.
 * - 20.05.→08.06.: Rest des alten Zählers 1.118 − 1.116 = 2 in 19 Tagen, Mai 12/19 · 2 = 1,263, Juni 7/19 · 2 = 0,737.
 * - 08.06.→01.07.: 5 in 23 Tagen (Juni).
 * - 01.07.→01.09.: 15 in 62 Tagen, Juli und August je 7,5.
 * - Zusammen: Mai 9,813, Juni 5,737, Juli 7,5, August 7,5.
 * - Ohne Stand am Tauschtag 20.05.→01.07.: (1.118 − 1.116) + (5 − 0) = 7 in 42 Tagen, Mai 12/42 · 7 = 2,0 (Mai 10,55),
 *   Juni 30/42 · 7 = 5,0.
 * Die Monatszeile nennt m³ mit einer Nachkommastelle; verglichen wird mit einer halben Stelle Spielraum (STEP).
 *
 * Auf v3.14 (ce119f4f) rechneten „Ablesungen zuerst“ 28,6 statt 30,5 m³ mit Warnung `decrease` (#111), und „Endstand am
 * Tauschtag“ zählte mit „Tausch zuerst“ den ganzen Endstand mit (1.143,5 m³).
 */
#[CoversClass(MeterService::class)]
final class DeviceSwapAfterReadingsTest extends ServiceTestCase
{
    private const SWAP = ['date' => '2021-06-08', 'old_final_counter' => 1118, 'new_initial_counter' => 0];
    private const BASE = [['2021-01-01', 1050], ['2021-03-01', 1080], ['2021-05-20', 1116], ['2021-07-01', 5], ['2021-09-01', 20]];
    private const WITH_DAY = ['2021-05' => 9.813, '2021-06' => 5.737, '2021-07' => 7.5, '2021-08' => 7.5];
    private const WITHOUT_DAY = ['2021-05' => 10.55, '2021-06' => 5.0, '2021-07' => 7.5, '2021-08' => 7.5];
    /** halbe Stelle der gerundeten Monatszeile (m³ mit einer Nachkommastelle) */
    private const STEP = 0.051;

    private string $id = '';

    /** Der Wasserzähler mit Gerät A seit 2020, ohne Ablesungen. */
    private function meter(): string
    {
        $this->store->write('wasser/readings.json', []);
        return $this->id = $this->setMeterDevices('wasser', [[
            'id' => 'd_a', 'serial' => null, 'installed_on' => '2020-01-01', 'initial_counter' => 1000.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null,
        ]]);
    }

    /** @param list<array{0:string,1:int|float}> $readings */
    private function enter(array $readings): void
    {
        foreach ($readings as [$d, $c]) $this->readings->create('wasser', ['meter_id' => $this->id, 'date' => $d, 'counter' => $c]);
    }

    /**
     * Monate Mai bis August 2021 (m³), Warnungen und je Tag die Geräte der Stände (A, B, C nach der Reihenfolge der Kette;
     * `-` ohne Gerät).
     *
     * @return array{months: array<string,float>, warnings: list<string>, devices: array<string,list<string>>}
     */
    private function outcome(): array
    {
        $meter = $this->meters->get('wasser', $this->id);
        $label = array_flip(array_column($meter['devices'], 'id'));
        $months = [];
        foreach ($this->consumption->forMeter('wasser', $meter) as $row) {
            if ($row['ym'] >= '2021-05' && $row['ym'] <= '2021-08') $months[$row['ym']] = (float)$row['m3'];
        }
        $devices = [];
        foreach ($this->readings->list('wasser', $this->id) as $r) {
            $devices[$r['date']][] = isset($r['device_id']) ? chr(65 + $label[$r['device_id']]) : '-';
        }
        $warnings = array_map(fn($w) => $w['type'] . '@' . $w['date'], $this->consumption->readingWarnings('wasser', $meter));
        return ['months' => $months, 'warnings' => $warnings, 'devices' => $devices];
    }

    /** @return array<string, array{0: list<array{0:string,1:int}>, 1: array<string,float>, 2: list<string>}> */
    public static function swapDays(): array
    {
        return [
            'Stand des neuen Zählers am Tauschtag (#111)' => [[['2021-06-08', 0]], self::WITH_DAY, ['B']],
            'Endstand des alten Zählers am Tauschtag'     => [[['2021-06-08', 1118]], self::WITH_DAY, ['A']],
            'beide Stände am Tauschtag'                   => [[['2021-06-08', 1118], ['2021-06-08', 0]], self::WITH_DAY, ['A', 'B']],
            'kein Stand am Tauschtag'                     => [[], self::WITHOUT_DAY, []],
        ];
    }

    /**
     * Tausch zuerst und Ablesungen zuerst rechnen dasselbe: dieselben Monatswerte von Hand, keine Warnung, dieselben
     * Geräte. Der Rest des alten Zählers (2 m³ zwischen dem letzten Stand und dem Endstand) steckt in Mai und Juni.
     *
     * @param list<array{0:string,1:int}> $onSwapDay
     * @param array<string,float> $months
     * @param list<string> $swapDay
     */
    #[DataProvider('swapDays')]
    public function testBothOrdersGiveTheSameNumbers(array $onSwapDay, array $months, array $swapDay): void
    {
        $readings = array_merge(self::BASE, $onSwapDay);
        usort($readings, fn($a, $b) => strcmp($a[0], $b[0]));
        $devices = ['2021-01-01' => ['A'], '2021-03-01' => ['A'], '2021-05-20' => ['A']]
            + ($swapDay !== [] ? ['2021-06-08' => $swapDay] : []) + ['2021-07-01' => ['B'], '2021-09-01' => ['B']];
        foreach (['Tausch zuerst' => true, 'Ablesungen zuerst' => false] as $order => $swapFirst) {
            $this->meter();
            if ($swapFirst) $this->meters->replaceDevice('wasser', $this->id, self::SWAP);
            $this->enter($readings);
            if (!$swapFirst) $this->meters->replaceDevice('wasser', $this->id, self::SWAP);
            $res = $this->outcome();
            self::assertSame(array_keys($months), array_keys($res['months']), "$order: Monate");
            foreach ($months as $ym => $v) self::assertEqualsWithDelta($v, $res['months'][$ym], self::STEP, "$order: $ym");
            self::assertSame([], $res['warnings'], "$order: keine Warnung");
            self::assertSame($devices, $res['devices'], "$order: Geräte");
        }
    }

    /** Gleichstand: genau zwischen Endstand (1.118) und Anfangsstand (0) bleibt der Stand beim neuen Gerät, in beiden Reihenfolgen. */
    public function testATieOnTheSwapDayStaysWithTheNewDevice(): void
    {
        foreach ([true, false] as $swapFirst) {
            $this->meter();
            if ($swapFirst) $this->meters->replaceDevice('wasser', $this->id, self::SWAP);
            $this->enter([['2021-05-20', 1116], ['2021-06-08', 559], ['2021-07-01', 565]]);
            if (!$swapFirst) $this->meters->replaceDevice('wasser', $this->id, self::SWAP);
            self::assertSame(['B'], $this->outcome()['devices']['2021-06-08'], $swapFirst ? 'Tausch zuerst' : 'Ablesungen zuerst');
        }
        $meter = $this->meters->get('wasser', $this->id);
        $at = fn(string $d, mixed $c = null): string => (string)MeterService::deviceFor($meter, $d, $c)['id'];
        self::assertSame('d_a', $at('2021-06-08', 559.01), 'knapp näher am Endstand: altes Gerät');
        self::assertNotSame('d_a', $at('2021-06-08', 559), 'Gleichstand: neues Gerät');
        self::assertNotSame('d_a', $at('2021-06-08', 558.99));
        self::assertNotSame('d_a', $at('2021-06-08'), 'ohne Stand nach dem Datum: der Tauschtag gehört dem neuen');
        self::assertSame('d_a', $at('2021-06-07', 0), 'vor dem Tauschtag zählt nur das Datum');
        self::assertNotSame('d_a', $at('2021-06-09', 1118), 'nach dem Tauschtag zählt nur das Datum');
    }

    /**
     * L-Z111b — Grenze: Ein Stand über dem Endstand des alten Geräts gehört nie dem alten. Kleiner Endstand 1,2, der
     * neue Zähler (ab 0) zeigt am Tauschtag schon 2,0 (näher an 1,2 als an 0), am 01.07. 5,0; davor 20.05. 1,0.
     * Von Hand: (1,2 − 1,0) + (5,0 − 0) = 5,2 m³ ab dem ersten Stand. Mit B2 ohne Grenze waren es still 1,0.
     */
    public function testAReadingAboveTheOldFinalIsNeverTheOldDevice(): void
    {
        foreach (['Tausch zuerst' => true, 'Ablesungen zuerst' => false] as $order => $swapFirst) {
            $this->store->write('wasser/readings.json', []);
            $this->id = $this->setMeterDevices('wasser', [['id' => 'd_a', 'serial' => null, 'installed_on' => '2020-01-01', 'initial_counter' => 0.0,
                'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
            $swap = ['date' => '2021-06-08', 'old_final_counter' => 1.2, 'new_initial_counter' => 0];
            if ($swapFirst) $this->meters->replaceDevice('wasser', $this->id, $swap);
            $this->enter([['2021-05-20', 1.0], ['2021-06-08', 2.0], ['2021-07-01', 5.0]]);
            if (!$swapFirst) $this->meters->replaceDevice('wasser', $this->id, $swap);
            $rows = $this->consumption->forMeter('wasser', $this->meters->get('wasser', $this->id));
            self::assertEqualsWithDelta(5.2, array_sum(array_map(fn($r) => (float)($r['m3'] ?? 0), $rows)), self::STEP * count($rows), "$order: Summe");
            $res = $this->outcome();
            self::assertSame(['2021-05-20' => ['A'], '2021-06-08' => ['B'], '2021-07-01' => ['B']], $res['devices'], "$order: Geräte");
            self::assertSame([], $res['warnings'], "$order: keine Warnung");
        }
    }

    /**
     * L-Z111d — die Fälle aus F2, F3 und dem Nachtrag (`fragen-z111-zaehlertausch.md`) mit dem Rechenweg der App, in
     * beiden Reihenfolgen gleich: [Anfang A, Endstand A, Anfang B], Stände (20.05., Tauschtag 08.06., 01.07.), Summe ab
     * dem ersten Stand (von Hand), Gerät des Stands am Tauschtag, Warnungen.
     *
     * @return array<string, array{0: array{0:float,1:float,2:float}, 1: list<float>, 2: float, 3: string, 4: list<string>}>
     */
    public static function roundingCases(): array
    {
        return [
            // F2: 2,0 > 1,2 + min(1, 1,2/4) = 1,5 → neu; (1,2 − 1,0) + (5,0 − 0) = 5,2
            'F2: kleiner Endstand, Stand des neuen darüber' => [[0.0, 1.2, 0.0], [1.0, 2.0, 5.0], 5.2, 'B', []],
            // (a): 1.118,3 ≤ 1.118 + 1 → Nähe → alt; 1.116 → 1.118,3 = 2,3, danach bleibt vom alten nichts (Stand über dem
            // Endstand: gerundet), das neue beginnt bei 0: 0 → 5,0 = 5,0; zusammen 7,3 (wirklich). Bis zur Korrektur am
            // Tauschtag fiel der Abschnitt des neuen Geräts weg (2,3)
            '(a) Endstand gerundet, Stand des alten knapp darüber' => [[1000.0, 1118.0, 0.0], [1116.0, 1118.3, 5.0], 7.3, 'A', ['swap_rounded:final']],
            // (b): 0,4 ≥ 0,5 − 1 → Nähe → neu; (1.118 − 1.116) + 0 (0,4 knapp unter dem Anfang: gerundet) + (5 − 0,4) = 6,6 (wirklich;
            // bis dahin 6,5)
            '(b) Anfang gerundet, Stand des neuen knapp darunter' => [[0.0, 1118.0, 0.5], [1116.0, 0.4, 5.0], 6.6, 'B', ['swap_rounded:initial']],
            // oben: 2,6 > 2,0 + min(1, 2/4) = 2,5 → neu; (2,0 − 1,8) + (2,6 − 0) + (3,0 − 2,6) = 3,2
            'Nachtrag oben: Endstand 2,0, Stand 2,6' => [[0.0, 2.0, 0.0], [1.8, 2.6, 3.0], 3.2, 'B', []],
            // unten: 0,6 ≥ 1,0 − 1 → Nähe → neu; (2,0 − 1,8) + 0 (0,6 knapp unter dem Anfang: gerundet) + (3,6 − 0,6) = 3,2
            // (wirklich; bis dahin fiel der Abschnitt über den Tausch weg: 3,0)
            'Nachtrag unten: Anfang 1,0, Stand 0,6' => [[0.0, 2.0, 1.0], [1.8, 0.6, 3.6], 3.2, 'B', ['swap_rounded:initial']],
        ];
    }

    /**
     * @param array{0:float,1:float,2:float} $dev
     * @param list<float> $stands
     * @param list<string> $warnings
     */
    #[DataProvider('roundingCases')]
    public function testTheRoundingMarginCasesInBothOrders(array $dev, array $stands, float $sum, string $swapDay, array $warnings): void
    {
        [$initA, $finalA, $initB] = $dev;
        foreach (['Tausch zuerst' => true, 'Ablesungen zuerst' => false] as $order => $swapFirst) {
            $this->store->write('wasser/readings.json', []);
            $this->id = $this->setMeterDevices('wasser', [['id' => 'd_a', 'serial' => null, 'installed_on' => '2020-01-01', 'initial_counter' => $initA,
                'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
            $swap = ['date' => '2021-06-08', 'old_final_counter' => $finalA, 'new_initial_counter' => $initB];
            if ($swapFirst) $this->meters->replaceDevice('wasser', $this->id, $swap);
            $this->enter([['2021-05-20', $stands[0]], ['2021-06-08', $stands[1]], ['2021-07-01', $stands[2]]]);
            if (!$swapFirst) $this->meters->replaceDevice('wasser', $this->id, $swap);
            $meter = $this->meters->get('wasser', $this->id);
            $rows = $this->consumption->forMeter('wasser', $meter);
            self::assertEqualsWithDelta($sum, array_sum(array_map(fn($r) => (float)($r['m3'] ?? 0), $rows)), self::STEP * count($rows), "$order: Summe");
            self::assertSame([$swapDay], $this->outcome()['devices']['2021-06-08'], "$order: Gerät am Tauschtag");
            $got = array_map(fn($w) => $w['type'] . (isset($w['kind']) ? ':' . $w['kind'] : ''), $this->consumption->readingWarnings('wasser', $meter));
            self::assertSame($warnings, $got, "$order: Warnungen");
        }
    }

    /**
     * Gas in m³: Der Spielraum ist eine Einheit des Zählerstands (1 m³), nicht der kWh. Endstand 5.000,4 m³, der neue
     * Zähler beginnt bei 0. 5.001,2 m³ am Tauschtag (0,8 über dem Endstand) gehört dem alten Gerät, mit Hinweis
     * „vermutlich gerundet“; 5.001,5 m³ (1,1 darüber) dem neuen.
     */
    public function testGasInCubicMetresHasAMarginOfOneCubicMetre(): void
    {
        $gid = $this->setMeterDevices('gas', [['id' => 'g_a', 'serial' => null, 'installed_on' => '2020-01-01', 'initial_counter' => 4000.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
        $this->meters->replaceDevice('gas', $gid, ['date' => '2021-06-08', 'old_final_counter' => 5000.4, 'new_initial_counter' => 0]);
        $meter = $this->meters->get('gas', $gid);
        self::assertSame('g_a', MeterService::deviceFor($meter, '2021-06-08', 5001.2)['id']);
        self::assertNotSame('g_a', MeterService::deviceFor($meter, '2021-06-08', 5001.5)['id']);
        // am Einbautag des ersten Geräts unter dessen Anfangsstand: kein Tausch, kein Hinweis
        $this->readings->create('gas', ['meter_id' => $gid, 'date' => '2020-01-01', 'counter' => 3999.5]);
        $this->readings->create('gas', ['meter_id' => $gid, 'date' => '2021-05-20', 'counter' => 4990]);
        $r = $this->readings->create('gas', ['meter_id' => $gid, 'date' => '2021-06-08', 'counter' => 5001.2]);
        self::assertSame('g_a', $r['device_id']);
        $hints = array_values(array_filter($this->consumption->readingWarnings('gas', $meter), fn($w) => $w['type'] === 'swap_rounded'));
        self::assertSame([['final', 5001.2, 5000.4]], array_map(fn($w) => [$w['kind'], $w['counter'], $w['swap_counter']], $hints));
    }

    /**
     * L-Z111b/L-Z111c — „vermutlich gerundet“ nur innerhalb des Spielraums, in beiden Reihenfolgen.
     * - Endstand 100, Anfang des neuen 500 (Spielraum oben min(1, 400/4) = 1, unten 1): 101 und 499 liegen genau am
     *   Rand, mit Hinweis. 250 und 450 liegen jenseits beider Grenzen, die Nähe entscheidet (250 → alt, 450 → neu), ohne
     *   Hinweis.
     * - Endstand 2,0, Anfang 4,0 (Spielraum oben 2/4 = 0,5): 2,5 am Rand, mit Hinweis; 2,8 liegt über 2,5 und unter
     *   3,0, die Nähe entscheidet (alt), ohne Hinweis, obwohl 2,8 weniger als eine Einheit über dem Endstand liegt.
     */
    public function testNoRoundingHintWhenBothLimitsApply(): void
    {
        $cases = [
            [100.0, 500.0, [90.0, 520.0], 101.0, 'A', ['final']],
            [100.0, 500.0, [90.0, 520.0], 250.0, 'A', []],
            [100.0, 500.0, [90.0, 520.0], 450.0, 'B', []],
            [100.0, 500.0, [90.0, 520.0], 499.0, 'B', ['initial']],
            [2.0, 4.0, [1.8, 4.5], 2.5, 'A', ['final']],
            [2.0, 4.0, [1.8, 4.5], 2.8, 'A', []],
        ];
        foreach ($cases as [$final, $init, [$before, $after], $c, $dev, $kinds]) {
            foreach (['Tausch zuerst' => true, 'Ablesungen zuerst' => false] as $order => $swapFirst) {
                $this->store->write('wasser/readings.json', []);
                $this->id = $this->setMeterDevices('wasser', [['id' => 'd_a', 'serial' => null, 'installed_on' => '2020-01-01', 'initial_counter' => 0.0,
                    'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
                $swap = ['date' => '2021-06-08', 'old_final_counter' => $final, 'new_initial_counter' => $init];
                if ($swapFirst) $this->meters->replaceDevice('wasser', $this->id, $swap);
                $this->enter([['2021-05-20', $before], ['2021-06-08', $c], ['2021-07-01', $after]]);
                if (!$swapFirst) $this->meters->replaceDevice('wasser', $this->id, $swap);
                self::assertSame([$dev], $this->outcome()['devices']['2021-06-08'], "$c, $order: Gerät");
                $hints = array_values(array_filter($this->consumption->readingWarnings('wasser', $this->meters->get('wasser', $this->id)),
                    fn($w) => $w['type'] === 'swap_rounded'));
                self::assertSame($kinds, array_column($hints, 'kind'), "$c, $order: Hinweis");
            }
        }
    }

    /** Das Datenmodell (DE und EN) nennt die Regel mit einem Beispiel, und die App rechnet das Beispiel so (Lektion 31). */
    public function testTheDocsDescribeTheRuleWithAnExampleTheAppComputes(): void
    {
        $root = dirname(__DIR__, 3);
        $flat = fn(string $f): string => (string)preg_replace('/\s+/u', ' ', (string)file_get_contents("$root/$f"));
        $de = $flat('docs/referenz/datenmodell.md');
        $en = $flat('docs/en/referenz/datenmodell.md');
        self::assertStringContainsString('Liegt er näher am Endstand des alten Geräts als am Anfangsstand des neuen, ist er der letzte Stand des alten.', $de);
        self::assertStringContainsString('Endstand 1.118, der neue Zähler beginnt bei 0. Ein Stand von 1.110 gehört zum alten Gerät, ein Stand von 3 zum neuen. Bei Gleichstand gilt das neue Gerät.', $de);
        self::assertStringContainsString('if it is closer to the final reading of the old device than to the initial reading of the new one, it is the last reading of the old device.', $en);
        self::assertStringContainsString('final reading 1,118, the new meter starts at 0. A reading of 1,110 belongs to the old device, a reading of 3 to the new one. On a tie, the new device applies.', $en);
        self::assertStringContainsString('**Grenzen:** Ein Stand über dem Endstand des alten Geräts gehört nie zum alten, einer unter dem Anfangsstand des neuen nie zum neuen.', $de);
        self::assertStringContainsString('**Limits:** a reading above the final reading of the old device never belongs to the old one, a reading below the initial reading of the new device never to the new one.', $en);
        self::assertStringContainsString('oben ab mehr als einer Einheit (1 m³ bzw. 1 kWh) über dem Endstand, bei End- und Anfangsstand näher als vier Einheiten ab mehr als einem Viertel ihres Abstands; unten ab mehr als einer Einheit unter dem Anfangsstand.', $de);
        self::assertStringContainsString('above, from more than one unit (1 m³ or 1 kWh) over the final reading, or from more than a quarter of their distance when final and initial reading are less than four units apart; below, from more than one unit under the initial reading.', $en);
        self::assertSame(1.0, MeterService::SWAP_ROUNDING, 'eine Einheit, wie die Doku sagt');
        $this->meter();
        $this->meters->replaceDevice('wasser', $this->id, self::SWAP);
        $meter = $this->meters->get('wasser', $this->id);
        self::assertSame('d_a', MeterService::deviceFor($meter, '2021-06-08', 1110)['id']);
        self::assertNotSame('d_a', MeterService::deviceFor($meter, '2021-06-08', 3)['id']);
        self::assertNotSame('d_a', MeterService::deviceFor($meter, '2021-06-08', 559)['id'], 'Gleichstand');
    }

    /**
     * Zwei Tausche nacheinander, beide nach den Ablesungen erfasst: B ab 08.06.2021, C ab 15.03.2022 (Endstand B 100,
     * C beginnt bei 0). Von Hand ab dem ersten Stand: (1.118 − 1.116) + (100 − 0) + (30 − 0) = 132 m³.
     */
    public function testTwoSwapsInARowAfterTheReadings(): void
    {
        $readings = [['2021-05-20', 1116], ['2021-07-01', 5], ['2021-09-01', 20], ['2022-01-01', 80], ['2022-03-15', 100],
                     ['2022-04-01', 6], ['2022-06-01', 30]];
        $second = ['date' => '2022-03-15', 'old_final_counter' => 100, 'new_initial_counter' => 0];
        foreach (['Tausch zuerst' => true, 'Ablesungen zuerst' => false] as $order => $swapFirst) {
            $this->meter();
            if ($swapFirst) { $this->meters->replaceDevice('wasser', $this->id, self::SWAP); $this->meters->replaceDevice('wasser', $this->id, $second); }
            $this->enter($readings);
            if (!$swapFirst) { $this->meters->replaceDevice('wasser', $this->id, self::SWAP); $this->meters->replaceDevice('wasser', $this->id, $second); }
            $meter = $this->meters->get('wasser', $this->id);
            $rows = $this->consumption->forMeter('wasser', $meter);
            $sum = array_sum(array_map(fn($r) => (float)($r['m3'] ?? 0), $rows));
            self::assertEqualsWithDelta(132.0, $sum, self::STEP * count($rows), "$order: Summe (gerundete Monate)");
            $res = $this->outcome();
            self::assertSame([], $res['warnings'], "$order: keine Warnung");
            self::assertSame(['2021-05-20' => ['A'], '2021-07-01' => ['B'], '2021-09-01' => ['B'], '2022-01-01' => ['B'],
                '2022-03-15' => ['B'], '2022-04-01' => ['C'], '2022-06-01' => ['C']], $res['devices'], "$order: Geräte");
        }
    }

    /** Ändern: Wer den Stand am Tauschtag korrigiert, ändert auch sein Gerät (dieselbe Regel). */
    public function testChangingTheCounterOnTheSwapDayMovesTheReading(): void
    {
        $this->meter();
        $this->meters->replaceDevice('wasser', $this->id, self::SWAP);
        $r = $this->readings->create('wasser', ['meter_id' => $this->id, 'date' => '2021-06-08', 'counter' => 0]);
        self::assertNotSame('d_a', $r['device_id']);
        self::assertSame('d_a', $this->readings->update('wasser', (string)$r['id'], ['counter' => 1118])['device_id']);
        self::assertNotSame('d_a', $this->readings->update('wasser', (string)$r['id'], ['counter' => 0.5])['device_id']);
    }

    /** Der CSV-Import (upsertMany) ordnet mit derselben Regel zu. */
    public function testTheCsvImportUsesTheSameRule(): void
    {
        $this->meter();
        $this->meters->replaceDevice('wasser', $this->id, self::SWAP);
        $this->readings->upsertMany('wasser', $this->id, [['date' => '2021-05-20', 'counter' => 1116], ['date' => '2021-06-08', 'counter' => 1118],
            ['date' => '2021-07-01', 'counter' => 5]]);
        self::assertSame(['2021-05-20' => ['A'], '2021-06-08' => ['A'], '2021-07-01' => ['B']], $this->outcome()['devices']);
    }

    /**
     * Home Assistant: Ein Wert am Tauschtag nahe dem Endstand ist ein Stand des alten Zählers und wird mit dessen letztem
     * Stand verglichen. 1.110 liegt unter 1.116: verdächtig (bis v3.14 hieß das Gerät „neu“, es gab keinen Vergleich).
     */
    public function testAPushOnTheSwapDayIsComparedWithTheOldDevice(): void
    {
        $this->meter();
        $this->enter([['2021-05-20', 1116]]);
        $this->meters->replaceDevice('wasser', $this->id, self::SWAP);
        $ingest = new IngestService($this->meters, $this->readings, $this->i18n);
        $res = $ingest->ingest(['utility' => 'wasser', 'meter_id' => $this->id, 'value' => 1110, 'date' => '2021-06-08']);
        self::assertTrue($res['suspect']);
        $stored = array_column($this->readings->list('wasser', $this->id), null, 'date')['2021-06-08'];
        self::assertSame('d_a', $stored['device_id']);
        self::assertTrue($stored['is_suspect'] ?? false);
    }

    /**
     * Rückfragen beim Erfassen: Gerätetausch dazwischen heißt verschiedene Geräte nach Tag und Stand. Nach dem Endstand
     * am Tauschtag fragt der erste Stand des neuen Zählers nicht „niedriger?“, und der Endstand ist nicht „höher als der
     * nächste Stand“ des neuen Zählers; ein Endstand unter dem letzten Stand des alten Zählers fragt dagegen „niedriger?“.
     */
    public function testTheEntryQuestionsUseTheSameRule(): void
    {
        $this->meter();
        $this->meters->replaceDevice('wasser', $this->id, self::SWAP);
        $this->enter([['2021-05-20', 1116], ['2021-06-08', 1118]]);
        $meter = $this->meters->get('wasser', $this->id);
        $first = $this->readings->plausibilityFor('wasser', $meter, '2021-07-01', 5.0);
        self::assertTrue($first['device_changed']);
        self::assertSame([], $first['issues']);
        $this->store->write('wasser/readings.json', []);
        $this->enter([['2021-05-20', 1116], ['2021-07-01', 5]]);
        self::assertSame([], $this->readings->plausibilityFor('wasser', $meter, '2021-06-08', 1118.0)['issues'], 'Endstand: kein „höher als der nächste“');
        $low = $this->readings->plausibilityFor('wasser', $meter, '2021-06-08', 1110.0);
        self::assertFalse($low['device_changed']);
        self::assertSame('lower', $low['issues'][0]['type'] ?? null);
    }

    /**
     * Die Fälle der gemeinsamen Fixture (`tests/fixtures/swap-day-devices.json`) rechnet die Erfassungsmaske im Browser
     * genauso (deviceChangedBetween, tests/plausibility.test.mjs): eine Regel an zwei Stellen, eine Probe (Lektion 92).
     */
    public function testTheSharedSwapDayCasesMatchTheBrowser(): void
    {
        $fx = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/tests/fixtures/swap-day-devices.json'), true);
        self::assertGreaterThanOrEqual(18, count($fx['cases']));
        foreach ($fx['cases'] as $c) {
            self::assertSame($c['changed'], MeterService::changesDevice($fx['meters'][$c['meter']],
                ['date' => $c['from'], 'counter' => $c['from_counter']], ['date' => $c['to'], 'counter' => $c['to_counter']]), $c['label']);
        }
    }

    /**
     * Vorverlegter Einbau des ersten Geräts (eine Ablesung vor dem Einbau) ändert die Gerätekette: Ein Altstand, den
     * vorher kein Gerät abdeckte und der ein fremdes Gerät trug, gehört danach dem ersten.
     */
    public function testBackdatingTheFirstDeviceReassignsWhatItNowCovers(): void
    {
        $this->meter();
        $this->meters->replaceDevice('wasser', $this->id, self::SWAP);
        $b = (string)$this->meters->get('wasser', $this->id)['devices'][1]['id'];
        $this->setReadings('wasser', $this->id, [['date' => '2019-12-01', 'counter' => 990.0, 'device_id' => $b]]);
        $this->readings->create('wasser', ['meter_id' => $this->id, 'date' => '2019-11-01', 'counter' => 985]);
        self::assertSame('2019-11-01', $this->meters->get('wasser', $this->id)['devices'][0]['installed_on']);
        self::assertSame(['2019-11-01' => ['A'], '2019-12-01' => ['A']], $this->outcome()['devices']);
    }

    /** Dasselbe, wenn das Ändern einer Ablesung (früheres Datum) den Einbau vorverlegt: Die Neuzuordnung bleibt gespeichert. */
    public function testBackdatingByAnEditKeepsTheReassignment(): void
    {
        $this->meter();
        $this->meters->replaceDevice('wasser', $this->id, self::SWAP);
        $b = (string)$this->meters->get('wasser', $this->id)['devices'][1]['id'];
        $this->setReadings('wasser', $this->id, [['date' => '2019-12-01', 'counter' => 990.0, 'device_id' => $b],
            ['date' => '2020-06-01', 'counter' => 1010.0, 'device_id' => 'd_a']]);
        $this->readings->update('wasser', 'r_001', ['date' => '2019-11-01', 'counter' => 985]);
        self::assertSame('2019-11-01', $this->meters->get('wasser', $this->id)['devices'][0]['installed_on']);
        self::assertSame(['2019-11-01' => ['A'], '2019-12-01' => ['A']], $this->outcome()['devices']);
    }

    /** Ablesungen ohne `device_id` (Altbestand) ordnet die Rechnung selbst zu, mit derselben Regel. */
    public function testReadingsWithoutADeviceFollowTheSameRule(): void
    {
        $this->meter();
        $this->meters->replaceDevice('wasser', $this->id, self::SWAP);
        $rows = array_map(fn($r) => ['date' => $r[0], 'counter' => (float)$r[1]], [...self::BASE, ['2021-06-08', 1118]]);
        usort($rows, fn($a, $b) => strcmp($a['date'], $b['date']));
        $this->setReadings('wasser', $this->id, $rows);
        $res = $this->outcome();
        self::assertSame(['-'], $res['devices']['2021-06-08'], 'ohne Gerät gespeichert');
        foreach (self::WITH_DAY as $ym => $v) self::assertEqualsWithDelta($v, $res['months'][$ym], self::STEP, $ym);
        self::assertSame([], $res['warnings']);
        // die Ablesungsprüfung ebenso: 20.05.→08.06. ist ein Abstand auf demselben Gerät (Rest des alten Zählers)
        $checks = new ReadingCheckService($this->store, $this->meters, $this->readings, $this->consumption, $this->settings);
        $iv = (new \ReflectionMethod($checks, 'intervals'))->invoke($checks, 'wasser', $this->meters->get('wasser', $this->id), $rows);
        $byFrom = array_column($iv, null, 'from');
        self::assertTrue($byFrom['2021-05-20']['valid']);
        self::assertEqualsWithDelta(2.0, $byFrom['2021-05-20']['raw'], 1e-9);
        self::assertFalse($byFrom['2021-06-08']['valid'], 'über den Tausch kein Abstand');
    }

    /**
     * Ausreißerprüfung bei Ständen ohne Gerät: Der Endstand am Tauschtag (1.118) und der erste Stand des neuen Zählers
     * (5) sind kein Paar desselben Geräts, also keine „Delle“, auch wenn der neue Zähler später über 1.118 steht.
     */
    public function testAnOldFinalOnTheSwapDayIsNoOutlierWithoutADevice(): void
    {
        $this->meter();
        $this->meters->replaceDevice('wasser', $this->id, self::SWAP);
        $this->setReadings('wasser', $this->id, [['date' => '2021-05-20', 'counter' => 1116.0], ['date' => '2021-06-08', 'counter' => 1118.0],
            ['date' => '2021-07-01', 'counter' => 5.0], ['date' => '2024-01-01', 'counter' => 1200.0]]);
        self::assertSame([], $this->outcome()['warnings']);
    }

    /**
     * Geschätzter Endstand einer Rechnung am Tauschtag (31.12.2025), gleich dem Endstand des alten Zählers (14.150):
     * Er gehört dem alten Gerät. Die Prüfung „Schätzung trotz Ablesung“ schreibt aus dessen Ständen fort: 12.000 am
     * 01.01., 14.000 am 20.12. → 2.000 in 353 Tagen, am 31.12. (364 Tage) 14.062,3; Abweichung 14.150 − 14.062,3 = 87,7.
     * Mit dem neuen Gerät gäbe es keinen Befund, und der Stand des neuen Zählers (30) hieße „später und niedriger“.
     */
    public function testAnEstimateOnTheSwapDayBelongsToTheOldDevice(): void
    {
        $sid = $this->setMeterDevices('strom', [
            ['id' => 's_a', 'serial' => 'S-A', 'installed_on' => '2024-01-01', 'initial_counter' => 10000.0, 'removed_on' => '2025-12-31',
             'final_counter' => 14150.0, 'reason' => null],
            ['id' => 's_b', 'serial' => 'S-B', 'installed_on' => '2025-12-31', 'initial_counter' => 0.0, 'removed_on' => null,
             'final_counter' => null, 'reason' => null],
        ]);
        $this->contracts->create('strom', ['meter_id' => $sid, 'provider' => 'Stadtwerke Musterstadt', 'tariff_name' => 'Basis', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30.0]], 'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 10.0]]]);
        $this->setReadings('strom', $sid, [['date' => '2025-01-01', 'counter' => 12000.0, 'device_id' => 's_a'],
            ['date' => '2025-12-20', 'counter' => 14000.0, 'device_id' => 's_a'], ['date' => '2026-01-10', 'counter' => 30.0, 'device_id' => 's_b']]);
        $bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $b = $bills->create('strom', ['meter_id' => $sid, 'period_from' => '2025-01-01', 'period_to' => '2025-12-31', 'issued_on' => '2026-01-15',
            'estimated_end_reading' => ['value' => 14150, 'on' => '2025-12-31']]);
        self::assertNull(BillService::backwardsNeighbor('strom', $b, $this->readings, $this->meters), 'kein Rückwärtslauf');
        $rights = new RightsService($this->settings, $this->i18n);
        $checks = new BillChecks($bills, $this->contracts, $this->meters, $this->readings, $this->consumption);
        $rights->register('estimate_despite_reading', fn(string $t, string $c): array => $checks->estimate($t, $c));
        $f = $rights->run('estimate_despite_reading', '2026-01-20');
        self::assertCount(1, $f);
        self::assertSame(87.7, $f[0]['facts']['delta_counter']);
    }

    /**
     * Rücknahme: Die umgehängten Ablesungen gehören zur Änderung des Tauschs. Gleich danach ist sie zurücknehmbar, und
     * die Rücknahme stellt Zähler und Ablesungen auf den Stand davor (RecordChanges, Rückgängig im Verlauf).
     */
    public function testUndoingTheSwapPutsTheReadingsBack(): void
    {
        $this->meter();
        $this->enter([...self::BASE, ['2021-06-08', 0]]);
        $before = RecordChanges::capture($this->store);
        $this->meters->replaceDevice('wasser', $this->id, self::SWAP);
        $changes = RecordChanges::diff($before, RecordChanges::capture($this->store));
        self::assertCount(3, array_filter($changes, fn($c) => $c['file'] === 'wasser/readings.json'), '08.06., 01.07., 01.09.');
        self::assertSame([], RecordChanges::conflicts($this->store, $changes), 'gleich danach zurücknehmbar');
        RecordChanges::restore($this->store, $changes);
        self::assertCount(1, $this->meters->get('wasser', $this->id)['devices']);
        self::assertSame(['d_a'], array_values(array_unique(array_column($this->readings->list('wasser', $this->id), 'device_id'))));
    }
}
