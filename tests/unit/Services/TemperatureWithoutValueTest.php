<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ConsumptionService;
use Energietracker\Services\DataIssues;
use Energietracker\Support\TemperatureRules;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.14.0 (Paket N) — Ein Tag ohne Mitteltemperatur (`avg: null` oder ohne `avg`), ohne Tiefst- oder Höchstwert oder nur
 * mit der Einstrahlung fehlt in der Rechnung wie ein Tag ohne Eintrag (Support\TemperatureRules::usable). Bis v3.13 rechnete
 * die Monatszeile `avg: null` als 0 °C (15 Gradtage), und fehlte ein Feld ganz, gab PHP eine Warnung, die der Fehler-Handler
 * zu einem Fehler 500 machte. Der Bestand meldet nichts (leer heißt „nicht eingetragen“, wie im Backup-Import).
 *
 * Handrechnung (Heizgrenze 15 °C, November 2025, an jedem Tag 5 °C): Ohne den 10.11. zählt der Monat 29 Tage mit Temperatur
 * und 29 × 10 = 290 Gradtage; mit `avg: null` als 0 °C waren es 290 + 15 = 305 an 30 Tagen.
 */
#[CoversClass(TemperatureRules::class)]
#[CoversClass(ConsumptionService::class)]
final class TemperatureWithoutValueTest extends ServiceTestCase
{
    /** @return array<string, array{0: mixed}> */
    public static function days(): array
    {
        return [
            'avg null' => [['avg' => null, 'min' => 1.0, 'max' => 9.0]],
            'ohne avg' => [['min' => 1.0, 'max' => 9.0]],
            'nur avg' => [['avg' => 5.0]],
            'min null' => [['avg' => 5.0, 'min' => null, 'max' => 9.0]],
            'nur Einstrahlung' => [['rad' => 1.5]],
            'leer' => [[]],
        ];
    }

    /** November-Zeile eines Gaszählers (Stände 01.10., 01.11., 01.12.) mit einem besonderen 10.11. (null: der Tag fehlt). */
    private function november(mixed $day): array
    {
        $temps = [];
        for ($t = strtotime('2025-10-01 12:00'); $t <= strtotime('2025-11-30 12:00'); $t += 86400) {
            $temps[date('Y-m-d', $t)] = ['avg' => 5.0, 'min' => 1.0, 'max' => 9.0];
        }
        if ($day === null) unset($temps['2025-11-10']); else $temps['2025-11-10'] = $day;
        $this->store->write('temperatures.json', $temps);
        $this->settings->set(['hdd_base_temp' => 15.0, 'weather_auto_fill' => false]);
        $m = $this->meters->list('gas')[0];
        $dev = (string)$m['devices'][0]['id'];
        $r = fn(string $id, string $date, float $c): array => ['id' => $id, 'meter_id' => $m['id'], 'date' => $date, 'counter' => $c, 'device_id' => $dev,
            'price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false];
        $this->store->write('gas/readings.json', [$r('r_n_1', '2025-10-01', 1000.0), $r('r_n_2', '2025-11-01', 1100.0), $r('r_n_3', '2025-12-01', 1250.0)]);
        $rows = $this->consumption->forMeter('gas', $this->meters->get('gas', (string)$m['id']), null, '2025-12-02');
        return array_values(array_filter($rows, fn($x) => $x['ym'] === '2025-11'))[0];
    }

    #[DataProvider('days')]
    public function testADayWithoutAValueCountsLikeAMissingDay(array $day): void
    {
        $nov = $this->november($day);
        $missing = $this->november(null);
        self::assertSame([29, 290.0], [$nov['temp_days'], $nov['hdd']], 'wie ein fehlender Tag (Handrechnung 29 × 10)');
        foreach (['avg_temp', 'min_temp', 'max_temp', 'hdd', 'temp_days', 'kwh_per_hdd'] as $f) self::assertSame($missing[$f], $nov[$f], $f);
        // ohne Meldung im Bestand (leer heißt „nicht eingetragen“)
        self::assertSame([], array_values(array_filter((new DataIssues($this->store))->scan(), fn($i) => $i['pot'] === 'temperatures')));
    }

    /** Der vollständige Tag zählt wie bisher; die Regel nimmt nur Tage ohne Wert heraus. */
    public function testACompleteDayStillCounts(): void
    {
        $nov = $this->november(['avg' => 5.0, 'min' => 1.0, 'max' => 9.0]);
        self::assertSame([30, 300.0], [$nov['temp_days'], $nov['hdd']]);
        $t = ['2025-11-09' => ['avg' => 5, 'min' => 1, 'max' => 9], '2025-11-10' => ['avg' => null, 'min' => 1, 'max' => 9],
              '2025-11-11' => ['min' => 1, 'max' => 9, 'rad' => 2.0], '2025-11-12' => ['avg' => '4,5', 'min' => 1, 'max' => 9, 'rad' => 2.0]];
        $u = TemperatureRules::usable($t);
        self::assertSame(['2025-11-09', '2025-11-12'], array_keys($u));
        self::assertSame(4.5, $u['2025-11-12']['avg']);
        self::assertSame(2.0, $u['2025-11-12']['rad'], 'die Einstrahlung eines brauchbaren Tags bleibt');
    }
}
