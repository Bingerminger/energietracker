<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BillingPeriodService;
use Energietracker\Services\BillService;
use Energietracker\Services\ReadingCheckService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.0 (#111) — Stände am Tauschtag, die nicht genau auf dem Endstand des alten Zählers liegen.
 *
 * Erfundener Wasserzähler: Gerät seit 01.01.2026 (Anfang 1.000 m³), Stände 01.03. 1.050, 01.05. 1.100, Tausch am 20.05.
 * (Endstand 1.118, das neue Gerät beginnt bei 0), danach 01.06. 3,4 und 01.07. 10,0. Am Tauschtag steht ein weiterer
 * Stand. Handrechnung (m³):
 * - Endstand genau 1.118: 1.100 → 1.118 = 18 bis 19.05., neues Gerät 0 → 3,4 = 3,4 vom 20. bis 31.05.; Mai 21,4, Jahr
 *   50 + 50 + 18 + 3,4 + 6,6 = 128.
 * - **Deutlich über dem Endstand** (1.121, 1.125): Er passt zu keinem Gerät. Über dem Endstand des alten (mehr als die
 *   Rundung) gehört er nie zum alten; für das neue (Anfang 0, elf Tage später 3,4) ist er eine Spitze. Er zählt nicht und
 *   steht bei den unplausiblen Ständen (Ansicht und „Zählerstände prüfen“): Mai 21,4, Jahr 128. Bis dahin zählte er als
 *   Verbrauch des neuen Geräts (Mai 1.143 m³).
 * - **Knapp darüber, gerundet** (1.118,4): Er gehört nach der Nähe zum alten, 1.100 → 1.118,4 = 18,4; das neue Gerät beginnt
 *   trotzdem am Tauschtag bei 0, 0 → 3,4 = 3,4. Mai 21,8, Jahr 128,4. Bis dahin fiel der Abschnitt des neuen Geräts weg (Mai
 *   18,4, Jahr 125), und „vermutlich gerundet“ stand nur in der Ansicht, nicht in der Prüfung der Zählerstände.
 * Beide Reihenfolgen (Tausch vor oder nach den Ablesungen) rechnen dasselbe.
 */
final class SwapDayCounterTest extends ServiceTestCase
{
    private const SWAP = ['date' => '2026-05-20', 'old_final_counter' => 1118, 'new_initial_counter' => 0];
    /** halbe Stelle der gerundeten Monatszeile (m³ mit einer Nachkommastelle) */
    private const STEP = 0.051;

    private string $id = '';

    private function setUpMeter(float $onSwapDay, bool $swapFirst): void
    {
        $this->store->write('wasser/readings.json', []);
        $this->id = $this->setMeterDevices('wasser', [['id' => 'd_a', 'serial' => null, 'installed_on' => '2026-01-01', 'initial_counter' => 1000.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
        if ($swapFirst) $this->meters->replaceDevice('wasser', $this->id, self::SWAP);
        foreach ([['2026-01-01', 1000], ['2026-03-01', 1050], ['2026-05-01', 1100], ['2026-05-20', $onSwapDay], ['2026-06-01', 3.4], ['2026-07-01', 10.0]] as [$d, $c]) {
            $this->readings->create('wasser', ['meter_id' => $this->id, 'date' => $d, 'counter' => $c]);
        }
        if (!$swapFirst) $this->meters->replaceDevice('wasser', $this->id, self::SWAP);
    }

    /**
     * Der Anfangsstand gilt nur bei einem Gerät, das ein anderes ablöst, als Stand vor dem ersten: Beim ersten Gerät ist er oft
     * nicht gepflegt (0). Ein fallender Stand dort bleibt ein „Stand fällt“ wie bisher, kein Ausreißer über dem Anfangsstand.
     */
    public function testTheFirstDeviceGetsNoStartFromItsInitialCounter(): void
    {
        $this->store->write('wasser/readings.json', []);
        $this->id = $this->setMeterDevices('wasser', [['id' => 'd_a', 'serial' => null, 'installed_on' => '2026-01-01', 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
        foreach ([['2026-03-01', 1500], ['2026-04-01', 1200]] as [$d, $c]) $this->readings->create('wasser', ['meter_id' => $this->id, 'date' => $d, 'counter' => $c]);
        $got = array_map(fn($w) => $w['type'] . '@' . $w['date'], $this->consumption->readingWarnings('wasser', $this->meters->get('wasser', $this->id)));
        self::assertSame(['decrease@2026-04-01'], $got);
    }

    /** @return array<string, array{0: float, 1: float, 2: float, 3: list<string>, 4: list<string>}> Stand, Mai, Jahr, Warnungen, Prüfung */
    public static function cases(): array
    {
        return [
            'Endstand genau'                 => [1118.0, 21.4, 128.0, [], []],
            'deutlich darüber (1.121)'       => [1121.0, 21.4, 128.0, ['outlier:spike@2026-05-20'], ['outlier:spike@2026-05-20']],
            'deutlich darüber (1.125)'       => [1125.0, 21.4, 128.0, ['outlier:spike@2026-05-20'], ['outlier:spike@2026-05-20']],
            'knapp darüber, gerundet (1.118,4)' => [1118.4, 21.8, 128.4, ['swap_rounded:final@2026-05-20'], []],
        ];
    }

    /**
     * Monate, Abrechnungsjahr, Warnungen der Ansicht und die Prüfung der Zählerstände (`skipped`: zählt nicht; `rounded`:
     * zählt, vermutlich gerundet), in beiden Reihenfolgen.
     *
     * @param list<string> $warnings
     * @param list<string> $skipped
     */
    #[DataProvider('cases')]
    public function testTheSwapDayReading(float $onSwapDay, float $may, float $year, array $warnings, array $skipped): void
    {
        foreach (['Tausch zuerst' => true, 'Ablesungen zuerst' => false] as $order => $swapFirst) {
            $this->setUpMeter($onSwapDay, $swapFirst);
            $meter = $this->meters->get('wasser', $this->id);
            $months = [];
            foreach ($this->consumption->forMeter('wasser', $meter) as $row) $months[(string)$row['ym']] = (float)($row['m3'] ?? 0);
            self::assertEqualsWithDelta($may, $months['2026-05'] ?? null, self::STEP, "$order: Mai");
            $sum = array_sum(array_filter($months, fn($k) => str_starts_with((string)$k, '2026-'), ARRAY_FILTER_USE_KEY));
            self::assertEqualsWithDelta($year, $sum, self::STEP * 7, "$order: Monate 2026");
            $bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
            $periods = (new BillingPeriodService($this->settings, $this->meters, $this->readings, $this->consumption, $bills))
                ->forTarget('wasser', $meter, false, '2026-12-31')['periods'];
            $p2026 = array_values(array_filter($periods, fn($p) => $p['from'] === '2026-01-01'))[0] ?? null;
            self::assertNotNull($p2026, "$order: Abrechnungsjahr 2026");
            self::assertEqualsWithDelta($year, (float)($p2026['m3'] ?? $p2026['kwh'] ?? 0), 0.05, "$order: Abrechnungsjahr 2026");
            $got = array_map(fn($w) => $w['type'] . (isset($w['kind']) ? ':' . $w['kind'] : '') . '@' . $w['date'],
                $this->consumption->readingWarnings('wasser', $meter));
            self::assertSame($warnings, $got, "$order: Warnungen der Ansicht");
            $checks = (new ReadingCheckService($this->store, $this->meters, $this->readings, $this->consumption, $this->settings))->forMeter('wasser', $meter, '2026-12-31');
            self::assertSame($skipped, array_map(fn($w) => $w['type'] . (isset($w['kind']) ? ':' . $w['kind'] : '') . '@' . $w['date'], $checks['skipped']),
                "$order: Prüfung, zählt nicht");
            $rounded = array_map(fn($w) => $w['type'] . ':' . $w['kind'] . '@' . $w['date'], $checks['rounded'] ?? []);
            self::assertSame(array_values(array_filter($warnings, fn($w) => str_starts_with($w, 'swap_rounded'))), $rounded, "$order: Prüfung, vermutlich gerundet");
        }
    }
}
