<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\CsvExportService;
use Energietracker\Services\DeliveryService;
use Energietracker\Services\ReadingImportService;
use Energietracker\Services\TemperatureService;
use Energietracker\Services\WeatherService;
use Energietracker\Support\DaySlots;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.1 (#141) — CSV-Import je Zähler mit zwei Zeilen am selben Tag: Es gilt die letzte Zeile, bei jedem Import.
 *
 * Erfundener Stromzähler: 01.03. 2.000, am 01.04. „früh“ 2.240 und „spät“ 2.255, 01.05. 2.490. Handrechnung (kWh):
 * März 2.255 − 2.000 = 255, April 2.490 − 2.255 = 235. Gälte die frühe Zeile: 240 und 250.
 * Bis v3.15.0 verglich der Import jede Zeile für sich mit dem Bestand: Die späte Zeile änderte beim zweiten Import nichts und
 * entfiel, die frühe blieb übrig und überschrieb den Stand.
 *
 * Am Tauschtag stehen zwei richtige Stände (Endstand des alten, Anfangsstand des neuen Geräts): je Gerät ein Stand. Ein Stand
 * „nur für die Abrechnung“ neben dem eigenen ist ebenfalls ein eigener Stand.
 */
#[CoversClass(ReadingImportService::class)]
#[CoversClass(DaySlots::class)]
final class CsvImportSameDayTest extends ServiceTestCase
{
    private const TABLE = "Datum;Zaehlerstand;Notiz\n2025-03-01;2000;\n2025-04-01;2240;früh\n2025-04-01;2255;spät\n2025-05-01;2490;\n";
    private const SWAP = '2025-04-10';

    private string $id;

    protected function setUp(): void
    {
        parent::setUp();
        $this->id = $this->setMeterDevices('strom', [self::device('d_a', '2025-01-01', 1000.0)]);
        $this->store->write('strom/readings.json', []);
    }

    /** @return array<string,mixed> */
    private static function device(string $id, string $on, float $initial, ?string $removed = null, ?float $final = null): array
    {
        return ['id' => $id, 'serial' => null, 'installed_on' => $on, 'initial_counter' => $initial, 'removed_on' => $removed,
                'final_counter' => $final, 'reason' => null];
    }

    /** Tausch am 10.04.: Endstand 2.300, das neue Gerät beginnt bei 4. */
    private function swapped(): void
    {
        $this->setMeterDevices('strom', [self::device('d_a', '2025-01-01', 1000.0, self::SWAP, 2300.0), self::device('d_b', self::SWAP, 4.0)]);
    }

    /** @return array<string,mixed> */
    private function import(string $csv, bool $dry = false): array
    {
        return (new ReadingImportService($this->readings, $this->meters, $this->i18n))->importCsv('strom', $this->id, $csv, $dry);
    }

    private function export(): string
    {
        return (new CsvExportService($this->consumption, $this->readings, $this->meters,
            new TemperatureService($this->store, $this->settings, new WeatherService()),
            new DeliveryService($this->store, $this->meters, $this->i18n), $this->i18n))->readings('strom', '1');
    }

    /** @return list<array{0:string,1:float,2:string}> Tag, Stand, Notiz */
    private function stands(): array
    {
        return array_map(fn($r) => [$r['date'], (float)$r['counter'], (string)$r['note']], $this->readings->stored('strom', $this->id));
    }

    /** @return array<string,float> */
    private function months(): array
    {
        $out = [];
        foreach ($this->consumption->forMeter('strom', (array)$this->meters->get('strom', $this->id)) as $m) $out[(string)$m['ym']] = round((float)$m['kwh'], 1);
        return $out;
    }

    /** @return list<int> neu, überschrieben, unverändert, übersprungen */
    private static function counts(array $r): array
    {
        return [$r['imported'], $r['overwritten'], $r['unchanged'], $r['skipped']];
    }

    public function testTheLastLineOfADayCountsAtEveryImport(): void
    {
        $late = ['2025-04-01', 2255.0, 'spät'];
        self::assertSame([3, 0, 1, 0], self::counts($this->import(self::TABLE)), 'die frühe Zeile ändert nichts, die Summe ist die Zahl der Zeilen');
        self::assertSame($late, $this->stands()[1]);
        self::assertSame(['2025-03' => 255.0, '2025-04' => 235.0], $this->months());

        // dieselbe Tabelle, fortgeschrieben um eine Zeile: 2.700 − 2.490 = 210 im Mai
        $longer = self::TABLE . "2025-06-01;2700;\n";
        self::assertSame([1, 0, 4, 0], self::counts($this->import($longer)));
        self::assertSame($late, $this->stands()[1], 'die frühe Zeile überschreibt den gespeicherten Stand nicht');
        self::assertSame(['2025-03' => 255.0, '2025-04' => 235.0, '2025-05' => 210.0], $this->months());

        self::assertSame([0, 0, 5, 0], self::counts($this->import($longer)));
        self::assertSame($late, $this->stands()[1]);
    }

    /** Die letzte Zeile ersetzt einen anderen gespeicherten Stand; die frühere rührt seine Merker nicht vorher an. */
    public function testTheLastLineReplacesTheStoredReadingOnce(): void
    {
        $old = $this->readings->create('strom', ['meter_id' => $this->id, 'date' => '2025-04-01', 'counter' => 2255, 'note' => 'von Hand']);
        $this->readings->update('strom', $old['id'], ['is_verified' => true]);
        $report = $this->import(self::TABLE);
        self::assertSame([2, 1, 1, 0], self::counts($report));
        $r = $this->readings->stored('strom', $this->id)[1];
        self::assertSame([$old['id'], 2255.0, 'spät', true], [$r['id'], (float)$r['counter'], $r['note'], $r['is_verified'] ?? null],
            'derselbe Stand mit neuer Notiz bleibt bestätigt');
    }

    /** Ein Preis, den nur die frühere Zeile nennt, bleibt wie bis v3.15.0 („ein leeres Preisfeld lässt den Preis, wie er ist“). */
    public function testAPriceOfTheEarlierLineStays(): void
    {
        $this->import("Datum;Zaehlerstand;Preis (ct)\n2025-04-01;2240;31,5\n2025-04-01;2255;\n");
        $r = $this->readings->stored('strom', $this->id);
        self::assertSame([1, 2255.0, 31.5], [count($r), (float)$r[0]['counter'], (float)$r[0]['price_cents']]);
    }

    /** Eine letzte Zeile, die das Speichern nicht annimmt, verdrängt die gültige davor nicht. */
    public function testALastLineThatCannotBeSavedDoesNotTakeTheDayAway(): void
    {
        $report = $this->import("Datum;Zaehlerstand\n2025-04-01;2240\n2025-04-01;-5\n");
        self::assertSame([1, 0, 0, 1], self::counts($report), implode(' | ', $report['errors']));
        self::assertSame([['2025-04-01', 2240.0, '']], $this->stands());
    }

    public function testTheOwnExportWithTwoReadingsOnADayChangesNothing(): void
    {
        foreach ([['2025-03-01', 2000, ''], ['2025-04-01', 2240, 'früh'], ['2025-04-01', 2255, 'spät'], ['2025-05-01', 2490, '']] as [$d, $c, $n]) {
            $this->readings->create('strom', ['meter_id' => $this->id, 'date' => $d, 'counter' => $c, 'note' => $n]);
        }
        $before = $this->store->read('strom/readings.json', []);
        self::assertSame([0, 0, 4, 0], self::counts($this->import($this->export())));
        self::assertSame($before, $this->store->read('strom/readings.json', []));
    }

    /** Tauschtag: Endstand 2.300 am alten, Anfangsstand 4 am neuen Gerät, je mit Notiz; beide Zeilen zählen, jede für ihr Gerät. */
    public function testOnTheDayOfASwapEachDeviceKeepsItsReading(): void
    {
        $this->swapped();
        foreach ([['2025-04-01', 2255, ''], [self::SWAP, 2300, 'Endstand'], [self::SWAP, 4, 'Anfang'], ['2025-05-01', 90, '']] as [$d, $c, $n]) {
            $this->readings->create('strom', ['meter_id' => $this->id, 'date' => $d, 'counter' => $c, 'note' => $n]);
        }
        $all = $this->store->read('strom/readings.json', []);
        $all[2]['attachment_id'] = 'foto_neu';
        $this->store->write('strom/readings.json', $all);
        $csv = $this->export();
        self::assertSame([0, 0, 4, 0], self::counts($this->import($csv)));
        self::assertSame($all, $this->store->read('strom/readings.json', []), 'der eigene Export ändert nichts');

        // nur die Zeile des alten Geräts geändert: der Stand des neuen bleibt mit Notiz und Foto
        self::assertSame([0, 1, 3, 0], self::counts($this->import(str_replace('Endstand', 'Endstand laut Protokoll', $csv))));
        $all[1]['note'] = 'Endstand laut Protokoll';
        self::assertSame($all, $this->store->read('strom/readings.json', []));

        // in einen leeren Zähler: beide Stände kommen an
        $before = $this->stands();
        $this->store->write('strom/readings.json', []);
        self::assertSame([4, 0, 0, 0], self::counts($this->import(str_replace('Endstand', 'Endstand laut Protokoll', $csv))));
        self::assertSame($before, $this->stands());
        self::assertSame(['d_a', 'd_a', 'd_b', 'd_b'], array_column($this->readings->stored('strom', $this->id), 'device_id'));
    }

    /** Eigener Stand 2.255 und Stand der Rechnung 2.262 „nur für die Abrechnung“ am selben Tag. */
    public function testAReadingForBillingOnlyIsAReadingOfItsOwn(): void
    {
        $this->readings->create('strom', ['meter_id' => $this->id, 'date' => '2025-04-01', 'counter' => 2255, 'note' => 'eigener']);
        $this->readings->create('strom', ['meter_id' => $this->id, 'date' => '2025-04-01', 'counter' => 2262, 'note' => 'Rechnung', 'is_billing_only' => true]);
        $csv = $this->export();
        self::assertSame([0, 0, 2, 0], self::counts($this->import($csv)));

        // eine eigene Tabelle ohne Merker meint den eigenen Stand
        self::assertSame([0, 1, 0, 0], self::counts($this->import("Datum;Zaehlerstand\n2025-04-01;2256\n")));
        self::assertSame([['2025-04-01', 2256.0, 'eigener'], ['2025-04-01', 2262.0, 'Rechnung']], $this->stands());

        // der Export in einen leeren Zähler bringt beide zurück, samt Merker
        $this->store->write('strom/readings.json', []);
        self::assertSame([2, 0, 0, 0], self::counts($this->import($csv)));
        self::assertSame([['2025-04-01', 2255.0, 'eigener'], ['2025-04-01', 2262.0, 'Rechnung']], $this->stands());
        self::assertSame([false, true], array_map(fn($r) => !empty($r['is_billing_only']), $this->readings->stored('strom', $this->id)));
    }

    /** Auch wer im Stapel schreibt, ohne die Datei vorher zu ordnen (Zeitreihen, Ladepunkte), legt je Tag einen Stand an: den letzten. */
    public function testTheBatchWriteKeepsOneReadingPerDay(): void
    {
        $this->swapped();
        $row = fn(string $d, float $c): array => ['date' => $d, 'counter' => $c];
        $rows = [$row('2025-04-01', 2240), $row('2025-04-01', 2255), $row(self::SWAP, 2299), $row(self::SWAP, 4), $row(self::SWAP, 2300)];
        $report = $this->readings->upsertMany('strom', $this->id, $rows);
        self::assertSame([3, 2], [$report['imported'], $report['overwritten']]);
        self::assertSame([['2025-04-01', 2255.0, ''], [self::SWAP, 2300.0, ''], [self::SWAP, 4.0, '']], $this->stands());
    }

    /** Die Vorschau nennt je Zeile dieselbe Wirkung, die der Import hat. */
    public function testTheDryRunNamesTheEffectOfEachLine(): void
    {
        $this->swapped();
        $a = $this->readings->create('strom', ['meter_id' => $this->id, 'date' => '2025-04-01', 'counter' => 2255, 'note' => 'spät']);
        $b = $this->readings->create('strom', ['meter_id' => $this->id, 'date' => self::SWAP, 'counter' => 2300]);
        $csv = "Datum;Zaehlerstand;Notiz\n2025-04-01;2240;früh\n2025-04-01;2255;spät\n2025-04-10;2300,4;\n2025-04-10;4;\n";
        $before = $this->store->read('strom/readings.json', []);
        $dry = $this->import($csv, true);
        self::assertSame([['superseded', null], ['same', $a['id']], ['overwrite', $b['id']], ['new', null]],
            array_map(fn($r) => [$r['effect'], $r['replaces']], $dry['rows']));
        self::assertSame(2, $dry['unchanged']);
        self::assertSame($before, $this->store->read('strom/readings.json', []), 'der Trockenlauf schreibt nichts');
        self::assertSame([1, 1, 2, 0], self::counts($this->import($csv)));
    }
}
