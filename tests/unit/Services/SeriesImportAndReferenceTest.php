<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\PeriodService;
use Energietracker\Services\ReadingImportService;
use Energietracker\Services\ReferenceService;
use Energietracker\Services\SeriesImportService;
use Energietracker\Support\LocalizedException;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.1.0 (Paket H8) — Zeitreihen aus Portalen mit Spaltenzuordnung (MKT-19)
 * und Einordnung mit eigenen Vergleichswerten (MKT-11).
 */
#[CoversClass(SeriesImportService::class)]
#[CoversClass(ReferenceService::class)]
final class SeriesImportAndReferenceTest extends ServiceTestCase
{
    private function series(): SeriesImportService
    {
        $periods = new PeriodService($this->store, $this->meters, $this->i18n);
        return new SeriesImportService(new ReadingImportService($this->readings, $this->meters, $this->i18n), $this->readings,
            $this->meters, $periods, $this->settings, $this->i18n);
    }

    /** Viertelstunden in Wh, Stempel = Intervallbeginn in Ortszeit, über beide Zeitumstellungen 2025. */
    private function quarterHours(string $from, string $to, float $wh, bool $endStamp = false): array
    {
        // auf UTC-Zeitstempeln laufen: „+15 minutes" auf der Ortszeit überspringt die doppelte Stunde im Herbst
        $tz = new \DateTimeZone('Europe/Berlin');
        $ts = (new \DateTimeImmutable("$from 00:00", $tz))->getTimestamp();
        $stop = (new \DateTimeImmutable("$to 00:00", $tz))->getTimestamp();
        $lines = ['Zeitstempel;Wirkenergie Bezug (Wh)'];
        $n = 0;
        for (; $ts < $stop; $ts += 900) {
            $stamp = (new \DateTimeImmutable('@' . ($endStamp ? $ts + 900 : $ts)))->setTimezone($tz);
            $lines[] = $stamp->format('d.m.Y H:i') . ';' . number_format($wh, 1, ',', '');
            $n++;
        }
        return [implode("\n", $lines), $n];
    }

    public function testQuarterHoursAcrossDstBecomeDailyCounters(): void
    {
        $id = (string)$this->meters->defaultId('strom');
        [$csv, $n] = $this->quarterHours('2025-03-29', '2025-03-31', 250.0);
        self::assertSame(96 + 92, $n, '30.03.: 23 Stunden');
        $map = ['skip_rows' => 1, 'date_col' => 0, 'value_col' => 1, 'value_kind' => 'consumption', 'unit_factor' => '0,001', 'start_counter' => '1000'];
        $dry = $this->series()->import('strom', $id, $csv, $map, true);
        self::assertSame(['2025-03-29', '2025-03-30'], [$dry['from'], $dry['to']]);
        self::assertSame([24.0, 23.0], array_column($dry['preview'], 'value'));
        self::assertEqualsWithDelta($n * 0.25, $dry['total'], 1e-6, 'Summe der Tage = Summe der Datei');
        self::assertSame([], $this->readings->list('strom', $id), 'Trockenlauf schreibt nichts');

        $this->series()->import('strom', $id, $csv, $map);
        $c = array_column($this->readings->list('strom', $id), 'counter', 'date');
        self::assertEquals(['2025-03-29' => 1000.0, '2025-03-30' => 1024.0, '2025-03-31' => 1047.0], $c);
        // erneut: überschreibt, keine Doppelten
        $this->series()->import('strom', $id, $csv, $map);
        self::assertCount(3, $this->readings->list('strom', $id));
    }

    public function testEndStampsAndCounterValues(): void
    {
        $id = (string)$this->meters->defaultId('strom');
        [$csv] = $this->quarterHours('2025-10-25', '2025-10-27', 100.0, true);
        $r = $this->series()->import('strom', $id, $csv, ['skip_rows' => 1, 'date_col' => 0, 'value_col' => 1,
            'value_kind' => 'consumption', 'unit_factor' => 0.001, 'interval_stamp' => 'end', 'start_counter' => 0], true);
        self::assertSame([9.6, 10.0], array_column($r['preview'], 'value'), '26.10.: 25 Stunden; 00:00 gehört zum Vortag');

        // Zählerstand, einzelne Stände (v3.15.0, E46): der Wert mit dem spätesten Stempel des Tages, auf demselben Tag
        $csv = "2025-01-01T08:00:00+01:00;100,5\n2025-01-01T23:45:00+01:00;101,5\n2025-01-02T12:00:00Z;104\n2025-01-03T00:00:00+01:00;104,6\n";
        $r = $this->series()->import('strom', $id, $csv, ['date_col' => 0, 'value_col' => 1, 'value_kind' => 'counter'], false, '2026-12-09');
        self::assertSame(3, $r['readings']);
        self::assertEquals(['2025-01-01' => 101.5, '2025-01-02' => 104.0, '2025-01-03' => 104.6], array_column($this->readings->list('strom', $id), 'counter', 'date'));

        // Zählerstand, dichte Reihe (v3.15.0, B-12, E46): der Stand um 0 Uhr, also der späteste Wert bis zur Mitternacht zu
        // Beginn des Tags. Alle 30 Minuten vom 01.02. 00:00 bis 23:30 (48 Werte), je +0,5 ab 200: Stand des 01.02. = 200 (00:00),
        // des 02.02. = 223,5 (23:30); als einzelne Stände wäre es 01.02. = 223,5
        $tz = new \DateTimeZone('Europe/Berlin');
        $lines = [];
        for ($i = 0, $t = new \DateTimeImmutable('2025-02-01 00:00', $tz); $i < 48; $i++, $t = $t->modify('+30 minutes')) {
            $lines[] = $t->format('d.m.Y H:i') . ';' . number_format(200 + $i * 0.5, 1, ',', '');
        }
        $r = $this->series()->import('strom', $id, implode("\n", $lines), ['date_col' => 0, 'value_col' => 1, 'value_kind' => 'counter'], false, '2026-12-09');
        self::assertSame(2, $r['readings']);
        $c = array_column($this->readings->list('strom', $id), 'counter', 'date');
        self::assertEquals([200.0, 223.5], [$c['2025-02-01'], $c['2025-02-02']]);
    }

    /**
     * v3.14.0 — Ein Stempel, den es im Kalender nicht gibt, ist eine unlesbare Zeile, mit und ohne Zeitzone. Bis 3.14 rollte
     * PHP ihn still weiter (29.02.2027 → 01.03.2027, 31.06. → 01.07., 24:01 → Folgetag) und der Stand landete an einem
     * anderen Tag. 24:00 bleibt das Ende des Tages (0:00 des Folgetags), 29.02.2028 gibt es.
     */
    public function testATimestampThatDoesNotExistIsAnUnreadableRow(): void
    {
        $id = (string)$this->meters->defaultId('strom');
        $csv = "Zeitstempel;Stand\n"
            . "2027-02-29T10:00:00Z;50\n"          // Zeile 2: kein Schaltjahr
            . "2027-06-31T10:00:00+02:00;60\n"     // Zeile 3: der Juni hat 30 Tage
            . "2027-07-02T08:00:00Z;70\n"          // gültig: 02.07.2027
            . "2027-07-02T24:01:00Z;80\n"          // Zeile 5: 24:01
            . "2027-07-03T24:00:00Z;90\n"          // gültig: Ende des 03.07. = 04.07. 0:00 UTC = 02:00 Ortszeit → 04.07.
            . "04.07.2027 24:30;95\n"              // Zeile 7: ohne Zeitzone, 24:30
            . "05.07.2027 23:59:59;96\n"           // gültig: 05.07.2027
            . "05.07.2027 23:60;97\n"              // Zeile 9: Minute 60
            . "05.07.2027 23:59:60;98\n"           // Zeile 10: Sekunde 60 (rollte auf den 06.07.)
            . "2028-02-29T10:00:00Z;100\n"         // gültig: Schaltjahr
            . "2028-03-01T00:00:00+01:00;100,5\n"; // gültig: Mitternacht zu Beginn des 01.03.2028
        // v3.15.0 (E46): einzelne Stände, je Tag der späteste Stempel auf seinem Tag: 02.07. 10:00, 04.07. 02:00 (Ortszeit),
        // 05.07. 23:59:59, 29.02. 11:00, 01.03. 00:00
        $map = ['skip_rows' => 1, 'date_col' => 0, 'value_col' => 1, 'value_kind' => 'counter'];
        $dry = $this->series()->import('strom', $id, $csv, $map, true, '2026-12-09');
        self::assertSame(6, $dry['skipped']);
        self::assertSame(array_map(fn(int $line, string $raw) => $this->i18n->t('errors.import.seriesRow', ['line' => $line, 'value' => $raw]),
            [2, 3, 5, 7, 9, 10], ['2027-02-29T10:00:00Z;50', '2027-06-31T10:00:00+02:00;60', '2027-07-02T24:01:00Z;80', '04.07.2027 24:30;95',
                                  '05.07.2027 23:60;97', '05.07.2027 23:59:60;98']),
            $dry['errors']);
        self::assertSame(['2027-07-02', '2027-07-04', '2027-07-05', '2028-02-29', '2028-03-01'], array_column($dry['preview'], 'date'));
        $this->series()->import('strom', $id, $csv, $map, false, '2026-12-09');
        self::assertEquals(['2027-07-02' => 70.0, '2027-07-04' => 90.0, '2027-07-05' => 96.0, '2028-02-29' => 100.0, '2028-03-01' => 100.5],
            array_column($this->readings->list('strom', $id), 'counter', 'date'), 'kein Stand an einem weitergerollten Tag');
    }

    public function testConsumptionNeedsAnAnchorAndPeriodMetersGetDays(): void
    {
        $id = (string)$this->meters->defaultId('strom');
        try {
            $this->series()->import('strom', $id, "2025-05-01;3\n2025-05-02;4\n", ['date_col' => 0, 'value_col' => 1, 'value_kind' => 'consumption']);
            self::fail('ohne Anker angenommen');
        } catch (LocalizedException $e) {
            self::assertSame('errors.import.anchorMissing', $e->key);
        }
        $this->readings->create('strom', ['meter_id' => $id, 'date' => '2025-05-01', 'counter' => 50]);
        $this->series()->import('strom', $id, "2025-05-01;3\n2025-05-02;4\n", ['date_col' => 0, 'value_col' => 1, 'value_kind' => 'consumption']);
        self::assertEquals(['2025-05-01' => 50.0, '2025-05-02' => 53.0, '2025-05-03' => 57.0], array_column($this->readings->list('strom', $id), 'counter', 'date'));

        $pm = (string)$this->meters->create('waerme', ['name' => 'UVI', 'installed_on' => '2025-01-01', 'capture' => 'period'])['id'];
        $r = $this->series()->import('waerme', $pm, "Datum;kWh\n01.02.2025;20\n02.02.2025;22\n", ['skip_rows' => 1, 'date_col' => 0, 'value_col' => 1, 'value_kind' => 'consumption']);
        self::assertSame('periods', $r['target']);
        self::assertCount(2, (new PeriodService($this->store, $this->meters, $this->i18n))->list('waerme', $pm));
        $this->expectException(LocalizedException::class);
        $this->series()->import('strom', $id, "x", ['date_col' => 0]);
    }

    /** Akzeptanz: 35.040 Viertelstunden in unter 5 s zu 365 Tagen, Jahressumme = Dateisumme. */
    public function testAYearOfQuarterHoursIsFast(): void
    {
        $id = (string)$this->meters->defaultId('strom');
        [$csv, $n] = $this->quarterHours('2025-01-01', '2026-01-01', 125.0);
        self::assertSame(35040, $n);
        $t0 = microtime(true);
        $r = $this->series()->import('strom', $id, $csv, ['skip_rows' => 1, 'date_col' => 0, 'value_col' => 1,
            'value_kind' => 'consumption', 'unit_factor' => 0.001, 'start_counter' => 0], true);
        self::assertLessThan(5.0, microtime(true) - $t0);
        self::assertSame(365, $r['days']);
        self::assertEqualsWithDelta(4380.0, $r['total'], 1e-6);
    }

    /** MKT-11: eigene Vergleichswerte, Wärmepumpe und Wallbox ausgeklammert, nur volle Jahre, Links nur für DE. */
    public function testOwnReferenceValues(): void
    {
        $house = (string)$this->meters->defaultId('strom');
        $wp = (string)$this->meters->create('strom', ['name' => 'WP', 'installed_on' => '2024-01-01', 'role' => 'heat_pump'])['id'];
        $set = function (string $m, float $perMonth): void {
            $dev = $this->meters->get('strom', $m)['devices'][0]['id'];
            $all = array_values(array_filter((array)$this->store->read('strom/readings.json', []), fn($r) => $r['meter_id'] !== $m));
            for ($i = 0; $i <= 12; $i++) $all[] = ['id' => "r_{$m}_$i", 'meter_id' => $m, 'device_id' => $dev, 'date' => date('Y-m-d', (int)strtotime("2025-01-01 +$i months")),
                'counter' => $perMonth * $i, 'price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false];
            $this->store->write('strom/readings.json', $all);
        };
        $set($house, 250); $set($wp, 300);
        $svc = new ReferenceService($this->consumption, $this->meters, $this->settings);
        $r = $svc->compare(2025);
        self::assertEqualsWithDelta(3000, $r['strom']['kwh'], 1, 'ohne den Wärmepumpenstrom');
        self::assertTrue($r['strom']['special_household']);
        self::assertNull($r['strom']['delta_pct'], 'ohne eigenen Vergleichswert keine Einordnung');
        self::assertSame(ReferenceService::LINKS, $r['links']);
        $this->settings->set(['reference_strom_kwh' => 2500, 'reference_source' => '  Stromspiegel, eigene Angabe  ']);
        $r = $svc->compare(2025);
        self::assertSame(20.0, $r['strom']['delta_pct']);
        self::assertSame('Stromspiegel, eigene Angabe', $r['source']);
        self::assertNull($svc->compare(2026)['strom']['delta_pct'] ?? null, 'unvollständiges Jahr');
        $this->settings->set(['country' => 'AT']);
        self::assertSame([], $svc->compare(2025)['links']);
    }
}
