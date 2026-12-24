<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ReadingImportService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 — Der CSV-Import je Zähler schützt gespeicherte Stände wie der Umzug seit v3.14:
 *  - Derselbe Stand an einem Tag der Datei bleibt unberührt (Notiz, „geschätzt“, Herkunft, Merker) und zählt als
 *    `unchanged`, nicht als überschrieben. Bis v3.14 leerte der Import Notiz und „geschätzt“ auch dann.
 *  - Ein anderer Stand ersetzt den gespeicherten; dessen Notiz bleibt, wenn die Datei für die Zeile keine hat (keine
 *    Spalte oder leere Zelle), „geschätzt“ bleibt, wenn die Datei keine Spalte dafür hat. Mit Spalte gilt die Datei.
 *  - Der Trockenlauf rechnet dasselbe (`unchanged`) und schreibt nichts.
 */
#[CoversClass(ReadingImportService::class)]
final class CsvImportProtectsStoredReadingsTest extends ServiceTestCase
{
    private string $meterId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->meterId = $this->setMeterDevices('strom', [[
            'id' => 'd1', 'serial' => null, 'installed_on' => '2025-01-01', 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null,
        ]]);
        $this->readings->create('strom', ['meter_id' => $this->meterId, 'date' => '2025-03-01', 'counter' => 100.0,
            'note' => 'Zähler im Keller', 'is_estimated' => true]);
        $this->readings->create('strom', ['meter_id' => $this->meterId, 'date' => '2025-04-01', 'counter' => 200.0,
            'note' => 'abgelesen von Hand', 'is_estimated' => true]);
    }

    private function import(string $csv, bool $dry = false): array
    {
        return (new ReadingImportService($this->readings, $this->meters, $this->i18n))->importCsv('strom', $this->meterId, $csv, $dry);
    }

    /** @return array<string,array<string,mixed>> Tag → gespeicherter Stand */
    private function stored(): array
    {
        $out = [];
        foreach ($this->readings->list('strom', $this->meterId) as $r) $out[$r['date']] = $r;
        return $out;
    }

    public function testTheSameValueLeavesTheStoredReadingUntouched(): void
    {
        $before = $this->stored();
        $report = $this->import("datum;zählerstand\n01.03.2025;100\n01.04.2025;200,0\n");
        self::assertSame(0, $report['imported']);
        self::assertSame(0, $report['overwritten']);
        self::assertSame(2, $report['unchanged']);
        self::assertSame($before, $this->stored(), 'Notiz und „geschätzt“ bleiben, nichts wird geschrieben');
    }

    public function testAnotherValueReplacesTheReadingButKeepsItsNoteAndEstimateWithoutColumns(): void
    {
        $report = $this->import("datum;zählerstand\n01.04.2025;210\n01.05.2025;300\n");
        self::assertSame(1, $report['imported']);
        self::assertSame(1, $report['overwritten']);
        self::assertSame(0, $report['unchanged']);
        $s = $this->stored();
        self::assertSame(210.0, (float)$s['2025-04-01']['counter']);
        self::assertSame('abgelesen von Hand', $s['2025-04-01']['note']);
        self::assertTrue($s['2025-04-01']['is_estimated']);
        self::assertSame('', $s['2025-05-01']['note'], 'ein neuer Stand bekommt nichts geschenkt');
        self::assertFalse($s['2025-05-01']['is_estimated']);
        self::assertSame('Zähler im Keller', $s['2025-03-01']['note'], 'der Tag ohne Zeile bleibt ohnehin');
    }

    public function testWithColumnsTheFileWinsButAnEmptyNoteDeletesNothing(): void
    {
        $this->import("datum;zählerstand;notiz;geschätzt\n01.03.2025;110;;nein\n01.04.2025;210;neu notiert;nein\n");
        $s = $this->stored();
        self::assertSame('Zähler im Keller', $s['2025-03-01']['note'], 'leere Zelle löscht die Notiz nicht');
        self::assertFalse($s['2025-03-01']['is_estimated'], 'Spalte „geschätzt“: die Datei gilt');
        self::assertSame('neu notiert', $s['2025-04-01']['note']);
        self::assertFalse($s['2025-04-01']['is_estimated']);
    }

    public function testTheSameValueWithOtherColumnsTakesTheFileLikeTheRoundtrip(): void
    {
        // nur die Notiz anders (März) bzw. nur „geschätzt“ anders (Mai): je eine Änderung, die die Datei bringt
        $this->readings->create('strom', ['meter_id' => $this->meterId, 'date' => '2025-05-01', 'counter' => 300.0, 'note' => 'Mai']);
        $report = $this->import("datum;zählerstand;notiz;geschätzt\n01.03.2025;100;andere Notiz;ja\n01.04.2025;200;;ja\n01.05.2025;300;Mai;ja\n");
        self::assertSame([2, 1], [$report['overwritten'], $report['unchanged']]);
        $s = $this->stored();
        self::assertSame(['andere Notiz', true], [$s['2025-03-01']['note'], $s['2025-03-01']['is_estimated']]);
        self::assertSame(['Mai', true], [$s['2025-05-01']['note'], $s['2025-05-01']['is_estimated']]);
        self::assertSame(['abgelesen von Hand', true], [$s['2025-04-01']['note'], $s['2025-04-01']['is_estimated']],
            'leere Notiz und dasselbe „geschätzt“: nichts zu ändern');
    }

    public function testReimportingTheOwnExportChangesNothing(): void
    {
        $this->readings->create('strom', ['meter_id' => $this->meterId, 'date' => '2025-05-01', 'counter' => 300.0,
            'is_billing_only' => true, 'reported_on' => '2025-05-03', 'price_cents' => 31.5]);
        $before = $this->stored();
        $csv = (new \Energietracker\Services\CsvExportService($this->consumption, $this->readings, $this->meters,
            new \Energietracker\Services\TemperatureService($this->store, $this->settings, new \Energietracker\Services\WeatherService()),
            new \Energietracker\Services\DeliveryService($this->store, $this->meters, $this->i18n), $this->i18n))->readings('strom', '1');
        $report = $this->import($csv);
        self::assertSame([0, 0, 3], [$report['imported'], $report['overwritten'], $report['unchanged']], $csv);
        self::assertSame($before, $this->stored());
    }

    public function testTheDryRunCountsTheSameAndWritesNothing(): void
    {
        $before = $this->stored();
        $report = $this->import("datum;zählerstand\n01.03.2025;100\n01.04.2025;250\n01.05.2025;300\n", true);
        self::assertTrue($report['dry_run']);
        self::assertSame(1, $report['unchanged']);
        self::assertCount(3, $report['rows'], 'die Vorschau sieht weiter alle Zeilen');
        self::assertSame($before, $this->stored());
        $real = $this->import("datum;zählerstand\n01.03.2025;100\n01.04.2025;250\n01.05.2025;300\n");
        self::assertSame([1, 1, 1], [$real['unchanged'], $real['overwritten'], $real['imported']]);
    }
}
