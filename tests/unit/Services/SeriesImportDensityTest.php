<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\PeriodService;
use Energietracker\Services\ReadingImportService;
use Energietracker\Services\SeriesImportService;
use Energietracker\Support\LocalizedException;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (E46, P4b-F7) — Zeitreihen-Import mit Zählerständen: die 0-Uhr-Regel nur bei dichten Reihen
 * (SeriesImportService::isDense: mindestens 24 Werte, Median der Abstände höchstens 60 Minuten), einzelne Stände mit der
 * spätesten Uhrzeit ihres Tags; eine dichte Datei nur mit Werten von heute meldet `errors.import.onlyToday` statt
 * `errors.import.mappingInvalid`. Feste Tage (Tag der Daten übergeben), Zeitzone Europe/Berlin in der Zuordnung.
 */
#[CoversClass(SeriesImportService::class)]
final class SeriesImportDensityTest extends ServiceTestCase
{
    private const TODAY = '2026-11-23';
    private const MAP = ['skip_rows' => 1, 'date_col' => 0, 'value_col' => 1, 'value_kind' => 'counter', 'tz' => 'Europe/Berlin'];

    private function series(): SeriesImportService
    {
        $periods = new PeriodService($this->store, $this->meters, $this->i18n);
        return new SeriesImportService(new ReadingImportService($this->readings, $this->meters, $this->i18n), $this->readings,
            $this->meters, $periods, $this->settings, $this->i18n);
    }

    /** @return array<int,float> `$n` Stempel ab 2026-01-01 00:00 UTC mit den Abständen aus `$gaps` (zyklisch, Sekunden) */
    private static function points(int $n, array $gaps): array
    {
        $out = [];
        $t = 1767225600;   // 2026-01-01T00:00:00Z
        for ($i = 0; $i < $n; $i++) {
            $out[$t] = (float)$i;
            $t += $gaps[$i % count($gaps)];
        }
        return $out;
    }

    /** Datei „Zeit;Stand“ mit Werten alle `$step` Minuten von `$from` (Ortszeit) bis einschließlich `$to`, Stand +0,25 je Wert ab 500. */
    private static function file(string $from, string $to, int $step): string
    {
        $tz = new \DateTimeZone('Europe/Berlin');
        $lines = ['Zeit;Stand'];
        $end = new \DateTimeImmutable($to, $tz);
        for ($i = 0, $t = new \DateTimeImmutable($from, $tz); $t <= $end; $i++, $t = $t->modify("+$step minutes")) {
            $lines[] = $t->format('d.m.Y H:i') . ';' . number_format(500 + $i * 0.25, 2, ',', '');
        }
        return implode("\n", $lines) . "\n";
    }

    /** @return array<string,float> Tag → gespeicherter Stand des Hauptzählers */
    private function stored(string $id): array
    {
        return array_map('floatval', array_column($this->readings->list('strom', $id), 'counter', 'date'));
    }

    public function testADenseSeriesNeedsADaysWorthOfValuesAndAnHourlyMedian(): void
    {
        self::assertSame(24, SeriesImportService::DENSE_MIN_POINTS, 'so viele Werte wie ein Tag im Stundentakt');
        self::assertSame(3600, SeriesImportService::DENSE_MAX_GAP);
        self::assertFalse(SeriesImportService::isDense(self::points(23, [900])), '23 Werte alle 15 Minuten: zu wenige');
        self::assertTrue(SeriesImportService::isDense(self::points(24, [900])), '24 Werte alle 15 Minuten');
        self::assertTrue(SeriesImportService::isDense(self::points(24, [3600])), 'stündlich');
        self::assertFalse(SeriesImportService::isDense(self::points(24, [3601])), 'eine Sekunde mehr als stündlich');
        self::assertFalse(SeriesImportService::isDense(self::points(400, [86400])), 'täglich');
        // Median, nicht der häufigste Abstand: ohne festen Takt (Home Assistant schreibt bei jeder Änderung)
        self::assertTrue(SeriesImportService::isDense(self::points(24, [600, 6000])), '12 × 10 und 11 × 100 Minuten: Median 10 Minuten');
        self::assertFalse(SeriesImportService::isDense(self::points(24, [6000, 600])), '12 × 100 und 11 × 10 Minuten: Median 100 Minuten');
        // gerade Zahl der Abstände: Mittel der beiden mittleren (60 und 61 Minuten → 60,5 Minuten)
        self::assertFalse(SeriesImportService::isDense(self::points(25, [3600, 3660])));
        self::assertTrue(SeriesImportService::isDense(self::points(25, [3600, 3600, 3660, 3540])), 'Mittel 60 Minuten');
        // einzelne Stände: täglich, an einem Tag zwei kurz hintereinander
        $p = self::points(30, [86400]);
        $p[array_key_last($p) + 600] = 99.0;
        self::assertFalse(SeriesImportService::isDense($p));
    }

    public function testOnlyDenseCountersFollowTheMidnightRule(): void
    {
        $id = (string)$this->meters->defaultId('strom');
        // 24 Werte stündlich ab 01.11. 01:00 bis 02.11. 00:00: dicht. Stand des 02.11. = der Wert um 00:00 (500 + 23 × 0,25)
        $dense = $this->series()->import('strom', $id, self::file('2026-11-01 01:00', '2026-11-02 00:00', 60), self::MAP, true, self::TODAY);
        self::assertSame([['date' => '2026-11-02', 'value' => 505.75]], $dense['preview']);
        // derselbe Tag ohne den letzten Wert (23 Werte, bis 23:00): einzelne Stände, der späteste Wert auf seinem Tag
        $sparse = $this->series()->import('strom', $id, self::file('2026-11-01 01:00', '2026-11-01 23:00', 60), self::MAP, true, self::TODAY);
        self::assertSame([['date' => '2026-11-01', 'value' => 505.5]], $sparse['preview']);
        // Verbrauch je Intervall bleibt, wie er war (Summe je Tag, keine 0-Uhr-Regel)
        $cons = $this->series()->import('strom', $id, self::file('2026-11-01 00:00', '2026-11-01 23:45', 15),
            ['value_kind' => 'consumption', 'start_counter' => 0] + self::MAP, true, self::TODAY);
        self::assertSame('2026-11-01', $cons['from']);
        self::assertSame('2026-11-01', $cons['to']);
    }

    public function testADenseFileWithValuesFromTodayOnlySaysSo(): void
    {
        $id = (string)$this->meters->defaultId('strom');
        // Download am Nachmittag: alle 15 Minuten von 00:15 bis 14:00 heute. Die Werte bilden den Stand von morgen.
        $today = self::file(self::TODAY . ' 00:15', self::TODAY . ' 14:00', 15);
        foreach ([true, false] as $dry) {
            try {
                $this->series()->import('strom', $id, $today, self::MAP, $dry, self::TODAY);
                self::fail('kein Stand für morgen erwartet');
            } catch (LocalizedException $e) {
                self::assertSame('errors.import.onlyToday', $e->key, $dry ? 'Trockenlauf' : 'Übernehmen');
            }
        }
        self::assertSame([], $this->stored($id), 'nichts geschrieben');
        self::assertSame('Die Datei enthält nur Werte von heute. Der Stand von morgen kommt nach Mitternacht.', $this->i18n->t('errors.import.onlyToday'));
        // mit dem Wert um 00:00 von heute: der Stand von heute, morgen fällt weg
        $withMidnight = self::file(self::TODAY . ' 00:00', self::TODAY . ' 14:00', 15);
        $this->series()->import('strom', $id, $withMidnight, self::MAP, false, self::TODAY);
        self::assertSame([self::TODAY => 500.0], $this->stored($id));
        // am Tag danach ist der Stand von morgen erreicht (die Datei endet vor seiner Mitternacht, der Tag liegt nicht mehr vorn)
        $next = $this->series()->import('strom', $id, $today, self::MAP, true, '2026-11-24');
        self::assertSame([['date' => '2026-11-24', 'value' => 513.75]], $next['preview']);
        // einzelne Stände von heute: der späteste auf seinem Tag, keine Meldung
        $single = "Zeit;Stand\n23.11.2026 08:00;600\n23.11.2026 14:00;601,5\n";
        $r = $this->series()->import('strom', $id, $single, self::MAP, true, self::TODAY);
        self::assertSame([['date' => self::TODAY, 'value' => 601.5]], $r['preview']);
        // eine Datei ohne lesbaren Tag bleibt bei der bisherigen Meldung
        try {
            $this->series()->import('strom', $id, "Zeit;Stand\nx;y\n", self::MAP, true, self::TODAY);
            self::fail('angenommen');
        } catch (LocalizedException $e) {
            self::assertSame('errors.import.mappingInvalid', $e->key);
        }
    }
}
