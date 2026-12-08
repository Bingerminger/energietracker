<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ConsumptionService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 (Paket B2) — Die Tagesabschnitte einer Monatsrechnung ([von, bis, Menge], je Zähler und Anfrage gemerkt)
 * bleiben klein: Bei täglichen Ständen ist das ein Abschnitt je Tag. Bis v3.13 trug jeder Abschnitt zwei Tage aus
 * DateTime::format(), unter PHP 8.5 je rund 250 Byte statt der zehn Zeichen; bei zwanzig Jahren Tageswerten für fünf
 * Zähler hielt eine Anfrage dafür 26 MB, der Jahresbericht mit Anhang scheiterte mit 128 MB am Speicher. Die Werte
 * bleiben dieselben (gleiche Tage, gleiche Mengen).
 *
 * Erfundener Stromzähler: zwei Jahre lang jeden Tag abgelesen, 8 kWh je Tag.
 */
#[CoversClass(ConsumptionService::class)]
final class CoverageSpanSizeTest extends ServiceTestCase
{
    private string $meterId = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->meterId = $this->setMeterDevices('strom', [['id' => 'd1', 'serial' => null, 'installed_on' => '2023-01-01',
            'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
        $rows = [];
        $counter = 1000.0;
        for ($t = strtotime('2023-01-01 12:00'); $t <= strtotime('2024-12-31 12:00'); $t += 86400) {
            $rows[] = ['date' => date('Y-m-d', $t), 'counter' => $counter, 'device_id' => 'd1'];
            $counter += 8.0;
        }
        $this->setReadings('strom', $this->meterId, $rows);
        $this->settings->set(['active_utilities' => ['strom']]);
    }

    /** @return array<string,array<string,list<array>>> der Zwischenspeicher der Tagesabschnitte (privat) */
    private function coverage(): array
    {
        return (new \ReflectionProperty($this->consumption, 'coverageMemo'))->getValue($this->consumption);
    }

    /** Die Abschnitte sind die Tage der Ablesungen mit ihrer Menge: von einer Ablesung bis zur nächsten. */
    public function testTheSpansAreTheReadingDays(): void
    {
        $meter = $this->meters->get('strom', $this->meterId);
        $this->consumption->forMeter('strom', $meter, null, '2025-01-15');
        $spans = array_merge(...array_values(array_values($this->coverage())[0]));
        self::assertCount(730, $spans, '731 Ablesungen, 730 Abstände von je einem Tag, keiner über eine Monatsgrenze');
        self::assertSame(['2023-01-01', '2023-01-02'], [$spans[0][0], $spans[0][1]]);
        self::assertSame(['2024-12-30', '2024-12-31'], [$spans[729][0], $spans[729][1]]);
        self::assertEqualsWithDelta(8.0, $spans[100][2], 1e-9);
    }

    /**
     * Ein Abschnitt kostet rund 320 Byte (ein Feld mit drei Werten, zwei Tage mit genau zehn Zeichen). Mit den Tagen aus
     * format() waren es rund 750 Byte.
     */
    public function testASpanStaysSmall(): void
    {
        $meter = $this->meters->get('strom', $this->meterId);
        // erst ein anderer Stichtag: Ablesungen, Temperaturen und Dienste sind dann geladen
        $this->consumption->forMeter('strom', $meter, null, '2025-01-14');
        $this->consumption->forMeter('strom', $meter, null, '2025-01-15');
        $memo = new \ReflectionProperty($this->consumption, 'coverageMemo');
        $all = $memo->getValue($this->consumption);
        self::assertCount(2, $all, 'ein Eintrag je Stichtag');
        $key = array_key_last($all);
        $n = count(array_merge(...array_values($all[$key])));
        unset($all);
        gc_collect_cycles();
        $before = memory_get_usage();
        $keep = $memo->getValue($this->consumption);
        unset($keep[$key]);
        $memo->setValue($this->consumption, $keep);
        unset($keep);
        gc_collect_cycles();
        $perSpan = ($before - memory_get_usage()) / $n;
        self::assertLessThan(450, $perSpan, sprintf('%.0f Byte je Abschnitt (gemessen rund 320; mit format() rund 750)', $perSpan));
        self::assertGreaterThan(100, $perSpan, 'der Eintrag wurde wirklich frei');
    }
}
