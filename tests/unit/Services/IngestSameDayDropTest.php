<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\IngestService;
use Energietracker\Services\IntervalService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 — Ein fallender Stand am selben Tag gilt beim Ingest als Verdacht wie bei einem Vortag. Bis v3.13 verglich der
 * Ingest nur mit Vortagen; mit Zeitstempel wurde der fallende Stand Stützwert der Viertelstunden, und der nächste Stand
 * verteilte die Differenz zu ihm: 1.000 → 990 → 1.001 ergab 11 kWh in einer Viertelstunde statt 1 kWh in einer halben
 * Stunde. Der Stützwert gilt als Vergleich nur auf demselben Gerät und ohne Überlauf; Zählertausch und Überlauf rechnen
 * weiter richtig. Feste Tage, Zeitzone Europe/Berlin.
 */
#[CoversClass(IngestService::class)]
#[CoversClass(IntervalService::class)]
final class IngestSameDayDropTest extends ServiceTestCase
{
    private IntervalService $iv;
    private IngestService $ingest;
    private string $meterId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->iv = new IntervalService($this->store, $this->settings);
        $this->ingest = new IngestService($this->meters, $this->readings, $this->i18n, $this->store, $this->iv);
        $this->meterId = $this->setMeterDevices('strom', [[
            'id' => 'd1', 'serial' => null, 'installed_on' => '2025-01-01', 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null,
        ]]);
    }

    private function at(string $local): int
    {
        return (new \DateTimeImmutable($local, new \DateTimeZone('Europe/Berlin')))->getTimestamp();
    }

    /** @return array<string,mixed> */
    private function push(string $local, float $value, ?string $date = null): array
    {
        $ts = (new \DateTimeImmutable($local, new \DateTimeZone('Europe/Berlin')))->format('c');
        return $this->ingest->ingest(['utility' => 'strom', 'meter' => $this->meterId, 'value' => $value, 'timestamp' => $ts] + ($date !== null ? ['date' => $date] : []));
    }

    /** Summe der Viertelstunden von `$from` bis vor `$to` (Ortszeit). */
    private function spread(string $from, string $to): float
    {
        $e = $this->iv->energy('strom', $this->meterId, (int)substr($from, 0, 4)) ?? [];
        $start = $this->iv->yearStart((int)substr($from, 0, 4));
        $sum = 0.0;
        for ($ts = $this->at($from); $ts < $this->at($to); $ts += 900) $sum += (float)($e[intdiv($ts - $start, 900)] ?? 0.0);
        return round($sum, 4);
    }

    private function dayReading(string $date): array
    {
        return array_values(array_filter($this->readings->list('strom', $this->meterId), fn($r) => $r['date'] === $date))[0];
    }

    public function testAFallingReadingOnTheSameDayIsSuspectAndTheNextSpreadsOnlyItsOwnDifference(): void
    {
        $this->setReadings('strom', $this->meterId, [['date' => '2026-03-09', 'counter' => 980.0, 'device_id' => 'd1']]);
        self::assertFalse($this->push('2026-03-10 10:00', 1000.0)['suspect']);
        $r = $this->push('2026-03-10 10:15', 990.0);
        self::assertSame([true, ['date' => '2026-03-10', 'counter' => 1000.0], 'updated'], [$r['suspect'], $r['previous'], $r['status']],
            'kleiner als der Stand desselben Tags: Verdacht, Antwort wie bisher');
        self::assertArrayNotHasKey('intervals', $r, 'bei Verdacht keine Viertelstunden');
        self::assertTrue($this->dayReading('2026-03-10')['is_suspect']);
        self::assertSame(1000.0, $this->iv->sample('strom', $this->meterId)['counter'], 'der Stützwert bleibt');
        $r = $this->push('2026-03-10 10:30', 1001.0);
        self::assertSame([false, 2], [$r['suspect'], $r['intervals']]);
        self::assertSame(1.0, $this->spread('2026-03-10 10:00', '2026-03-10 10:30'), '1 kWh über die halbe Stunde, nicht 11 kWh');
        self::assertSame(0.5, $this->spread('2026-03-10 10:15', '2026-03-10 10:30'));
        self::assertFalse($this->dayReading('2026-03-10')['is_suspect'] ?? false, 'der nächste Push ersetzt den Verdacht');
    }

    /** Ersetzt ein verdächtiger Stand den Tagesstand, bleibt der Stützwert der Vergleich: auch der zweite Rückgang ist Verdacht. */
    public function testASecondSmallerDropTheSameDayStaysSuspect(): void
    {
        $this->setReadings('strom', $this->meterId, [['date' => '2026-03-09', 'counter' => 95.0, 'device_id' => 'd1']]);
        $this->push('2026-03-10 10:00', 110.0);
        self::assertTrue($this->push('2026-03-10 10:15', 100.0)['suspect']);
        $r = $this->push('2026-03-10 10:30', 105.0);
        self::assertSame([true, 110.0], [$r['suspect'], $r['previous']['counter']], 'über dem Vortag, unter dem Stützwert');
        $r = $this->push('2026-03-10 10:45', 111.0);
        self::assertSame([false, 3], [$r['suspect'], $r['intervals']]);
        self::assertEqualsWithDelta(1.0, $this->spread('2026-03-10 10:00', '2026-03-10 10:45'), 0.0005, '3 × 0,3333 (vier Stellen je Viertelstunde)');
    }

    /** Ein einzelner zu hoher Stand hält die folgenden nur bis zum Ende des Tags (höchstens sechs Stunden darüber hinaus) fest. */
    public function testATooHighReadingHoldsOnlyUntilTheEndOfTheDay(): void
    {
        $this->setReadings('strom', $this->meterId, [['date' => '2026-03-09', 'counter' => 95.0, 'device_id' => 'd1']]);
        $this->push('2026-03-10 10:00', 110.0);
        self::assertFalse($this->push('2026-03-10 10:15', 99999.0)['suspect'], 'ein Sprung nach oben ist kein Verdacht (wie bisher)');
        self::assertTrue($this->push('2026-03-10 10:30', 111.0)['suspect']);
        self::assertTrue($this->push('2026-03-10 10:45', 112.0)['suspect'], 'am selben Tag bleibt der Stützwert der Vergleich');
        $r = $this->push('2026-03-11 00:05', 113.0);
        self::assertSame([false, 0], [$r['suspect'], $r['intervals']], 'am nächsten Tag: neuer Anfang');
        $r = $this->push('2026-03-11 00:20', 113.25);
        self::assertSame([false, 2], [$r['suspect'], $r['intervals']]);
        self::assertSame(0.25, $this->spread('2026-03-11 00:00', '2026-03-11 00:30'), 'die Viertelstunden laufen wieder');
    }

    public function testADeviceSwapIsANewStartEvenWhenTheNewCounterIsHigher(): void
    {
        $this->setReadings('strom', $this->meterId, [['date' => '2026-03-09', 'counter' => 50000.0, 'device_id' => 'd1']]);
        $this->push('2026-03-10 09:00', 50001.0);
        self::assertSame('d1', $this->iv->sample('strom', $this->meterId)['device_id'] ?? null, 'der Stützwert kennt sein Gerät');
        // Tausch am 11.03.: das alte Gerät endet, das neue beginnt bei 3 bzw. bei 60.000 (gebrauchter Zähler)
        foreach ([3.0, 60000.0] as $start) {
            $this->setMeterDevices('strom', [
                ['id' => 'd1', 'serial' => null, 'installed_on' => '2025-01-01', 'initial_counter' => 0.0, 'removed_on' => '2026-03-11', 'final_counter' => 50001.0, 'reason' => 'swap'],
                ['id' => 'd2', 'serial' => null, 'installed_on' => '2026-03-11', 'initial_counter' => $start, 'removed_on' => null, 'final_counter' => null, 'reason' => null],
            ], $this->meterId);
            $this->store->write(IntervalService::INDEX, ['series' => [], 'samples' => ['strom/' . $this->meterId => ['ts' => $this->at('2026-03-10 23:55'), 'counter' => 50001.0, 'device_id' => 'd1']]]);
            $r = $this->push('2026-03-11 00:10', $start);
            self::assertSame([false, 0], [$r['suspect'], $r['intervals']], "neues Gerät ab $start: kein Verdacht, neuer Anfang");
            $r = $this->push('2026-03-11 00:25', $start + 0.5);
            self::assertSame([false, 2], [$r['suspect'], $r['intervals']]);
            self::assertSame(0.5, $this->spread('2026-03-11 00:00', '2026-03-11 00:30'), "nur der Verbrauch des neuen Geräts ($start)");
            $this->store->delete(IntervalService::DIR . '/' . IntervalService::energyId('strom', $this->meterId, 2026) . '.json');
            $this->setReadings('strom', $this->meterId, [['date' => '2026-03-09', 'counter' => 50000.0, 'device_id' => 'd1']]);
        }
    }

    /** Tausch mitten am Tag: morgens noch das alte Gerät, der Tausch wird erfasst, mittags kommt der Stand des neuen. */
    public function testADeviceSwapInTheMiddleOfTheDay(): void
    {
        $this->setReadings('strom', $this->meterId, [['date' => '2026-03-09', 'counter' => 50000.0, 'device_id' => 'd1']]);
        self::assertFalse($this->push('2026-03-11 10:00', 50000.5)['suspect']);
        self::assertSame('d1', $this->dayReading('2026-03-11')['device_id']);
        $this->setMeterDevices('strom', [
            ['id' => 'd1', 'serial' => null, 'installed_on' => '2025-01-01', 'initial_counter' => 0.0, 'removed_on' => '2026-03-11', 'final_counter' => 50000.6, 'reason' => 'swap'],
            ['id' => 'd2', 'serial' => null, 'installed_on' => '2026-03-11', 'initial_counter' => 3.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null],
        ], $this->meterId);
        $r = $this->push('2026-03-11 12:15', 3.0);
        self::assertSame([false, 0, 'updated'], [$r['suspect'], $r['intervals'], $r['status']], 'kein Vergleich mit dem Stand des alten Geräts');
        self::assertSame('d2', $this->dayReading('2026-03-11')['device_id'], 'der Stand des Tags gehört jetzt zum neuen Gerät');
        $r = $this->push('2026-03-11 12:30', 3.4);
        self::assertSame([false, 1], [$r['suspect'], $r['intervals']]);
        self::assertEqualsWithDelta(0.4, $this->spread('2026-03-11 10:00', '2026-03-11 13:00'), 0.0001, 'nur der Verbrauch des neuen Geräts');
        self::assertTrue($this->push('2026-03-11 12:45', 2.0)['suspect'], 'ein Rückgang auf dem neuen Gerät bleibt Verdacht');
    }

    public function testARolloverTheSameDayIsNoSuspicion(): void
    {
        $this->setMeterDevices('strom', [[
            'id' => 'd1', 'serial' => null, 'installed_on' => '2025-01-01', 'digits' => 5, 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null,
        ]], $this->meterId);
        $this->setReadings('strom', $this->meterId, [['date' => '2026-03-09', 'counter' => 99990.0, 'device_id' => 'd1']]);
        $this->push('2026-03-10 10:00', 99995.0);
        $r = $this->push('2026-03-10 10:15', 3.0);
        self::assertSame([false, 0], [$r['suspect'], $r['intervals']], 'Überlauf mit bekannter Stellenzahl: kein Verdacht, neuer Anfang');
        $r = $this->push('2026-03-10 10:30', 4.0);
        self::assertSame([false, 1, 1.0], [$r['suspect'], $r['intervals'], $this->spread('2026-03-10 10:15', '2026-03-10 10:30')]);
        // ein Sturz mitten im Zählbereich bleibt Verdacht
        self::assertTrue($this->push('2026-03-10 10:45', 1.0)['suspect']);
    }

    /** Ein Zeitstempel vor dem Stützwert ändert die Viertelstunden nicht; sein Stand unter dem des Tags ist Verdacht. */
    public function testAnOlderTimestampChangesNoQuarterHour(): void
    {
        $this->push('2026-03-10 10:00', 1000.0);
        $this->push('2026-03-10 10:30', 1001.0);
        $before = $this->iv->energy('strom', $this->meterId, 2026);
        $r = $this->push('2026-03-10 10:15', 1000.4);
        self::assertSame([true, 1001.0], [$r['suspect'], $r['previous']['counter']]);
        self::assertSame($before, $this->iv->energy('strom', $this->meterId, 2026));
        self::assertSame(['ts' => $this->at('2026-03-10 10:30'), 'counter' => 1001.0, 'device_id' => 'd1'], $this->iv->sample('strom', $this->meterId));
    }

    /** Ein Stapel in beliebiger Reihenfolge rechnet wie die einzelnen Pushes (sortiert nach Zeitpunkt). */
    public function testTheSameSequenceInABatch(): void
    {
        $this->setReadings('strom', $this->meterId, [['date' => '2026-03-09', 'counter' => 980.0, 'device_id' => 'd1']]);
        $item = fn(string $local, float $v) => ['utility' => 'strom', 'meter' => $this->meterId, 'value' => $v,
            'timestamp' => (new \DateTimeImmutable($local, new \DateTimeZone('Europe/Berlin')))->format('c')];
        $out = $this->ingest->ingestMany([$item('2026-03-10 10:30', 1001.0), $item('2026-03-10 10:00', 1000.0), $item('2026-03-10 10:15', 990.0)]);
        self::assertSame([false, false, true], array_column($out['results'], 'suspect'), 'in Eingabereihenfolge');
        self::assertSame([0, 1], [$out['failed'], $out['created']]);
        self::assertSame(1.0, $this->spread('2026-03-10 10:00', '2026-03-10 10:30'));
    }

    /** Ohne Zeitstempel: ein zweiter, kleinerer Push am selben Tag ist Verdacht; derselbe Wert nicht. */
    public function testWithoutATimestampASecondLowerPushTheSameDayIsSuspect(): void
    {
        $this->setReadings('strom', $this->meterId, [['date' => '2026-03-09', 'counter' => 980.0, 'device_id' => 'd1']]);
        $push = fn(float $v) => $this->ingest->ingest(['utility' => 'strom', 'meter' => $this->meterId, 'value' => $v, 'date' => '2026-03-10']);
        self::assertFalse($push(1000.0)['suspect']);
        self::assertFalse($push(1000.0)['suspect'], 'derselbe Wert noch einmal');
        $r = $push(999.0);
        self::assertSame([true, '2026-03-10', 'updated'], [$r['suspect'], $r['previous']['date'], $r['status']]);
        self::assertFalse($push(1000.2)['suspect'], 'danach wieder höher: gilt, der Verdacht ist ersetzt');
        self::assertCount(2, $this->readings->list('strom', $this->meterId), 'ein Stand je Tag');
        // Derselbe kleinere Stand noch einmal: Der Verdacht hat den Stand des Tags ersetzt, der Vergleich fällt auf den
        // Vortag zurück, und der Stand gilt (ohne Zeitstempel gibt es keinen anderen Bezug; Frage F1 des Pakets)
        self::assertTrue($push(999.5)['suspect']);
        self::assertFalse($push(999.5)['suspect'], 'beim zweiten Mal gegen den Vortag');
    }

    /** Mit Zeitstempel bleibt der Bezug: Derselbe kleinere Stand bleibt am selben Tag ein Verdacht. */
    public function testWithATimestampARepeatedLowerReadingStaysSuspect(): void
    {
        $this->setReadings('strom', $this->meterId, [['date' => '2026-03-09', 'counter' => 980.0, 'device_id' => 'd1']]);
        $this->push('2026-03-10 10:00', 1000.0);
        self::assertTrue($this->push('2026-03-10 10:15', 999.0)['suspect']);
        self::assertTrue($this->push('2026-03-10 10:30', 999.0)['suspect'], 'der Stützwert vom selben Tag bleibt der Vergleich');
    }

    /** Das Gerät am Stützwert geht durch Sicherung und Einspielen (der Index ist ein Topf des Backups). */
    public function testTheSampleKeepsItsDeviceThroughABackup(): void
    {
        $this->push('2026-03-10 10:00', 1000.0);
        $backups = new \Energietracker\Services\BackupService($this->store, $this->i18n);
        $backup = $backups->export(false);
        $this->store->write(IntervalService::INDEX, ['series' => [], 'samples' => []]);
        self::assertNull($this->iv->sample('strom', $this->meterId));
        $backups->import($backup);
        self::assertSame(['ts' => $this->at('2026-03-10 10:00'), 'counter' => 1000.0, 'device_id' => 'd1'], $this->iv->sample('strom', $this->meterId));
    }
}
