<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ClimateNormalService;
use Energietracker\Services\DeviceArrival;
use Energietracker\Services\PvWeatherModel;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 (Paket A3) — Saldo und Prognose der Einspeisung nach einem neuen Speicher auf derselben Grundlage, an von
 * Hand gerechneten Kleinfällen ohne Rauschen.
 *
 * Erfundener Standort: Einstrahlung je Tag fest je Kalendermonat (RAD), in jedem Jahr gleich. Mit Speicher speist die
 * Anlage je Tag K × Einstrahlung ein; vor dem Einbau dazu die Ladung, die der Speicher später aufnimmt (CHARGE je Tag).
 * Die Prognose bereinigt die Monate vor dem Einbau um die Ladung (DeviceArrival, seit v3.13.0); der Saldo
 * („Erwartet bei Abrechnung“) lernt aus den Ablesungsabständen (PvWeatherModel) und bereinigt sie jetzt genauso. Erwartet
 * ist also überall k′ = K. Alle Tage fest, kein „heute“.
 */
#[CoversClass(DeviceArrival::class)]
#[CoversClass(PvWeatherModel::class)]
final class FeedInBatteryBasisTest extends ServiceTestCase
{
    /** kWh/m² am Tag je Kalendermonat. */
    private const RAD = [1 => 0.8, 2 => 1.5, 3 => 2.8, 4 => 4.3, 5 => 5.2, 6 => 5.6, 7 => 5.4, 8 => 4.6, 9 => 3.2, 10 => 1.9, 11 => 1.0, 12 => 0.6];
    /** Einspeisung je kWh/m² mit Speicher. */
    private const K = 3.0;
    /** Ladung des Speichers je Tag (kWh), in jedem Monat gleich. */
    private const CHARGE = 2.0;
    /** Vergütung der Einspeisung (ct/kWh). */
    private const CT = 10.0;

    /** @var array<string,list<array<string,mixed>>> */
    private array $metersOf = [];
    /** @var array<string,list<array<string,mixed>>> */
    private array $readingsOf = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->settings->set(['active_utilities' => ['strom', 'pv_einspeisung', 'pv_erzeugung']]);
        foreach (['strom', 'pv_einspeisung', 'pv_erzeugung'] as $u) {
            foreach (['meters', 'readings', 'contracts'] as $pot) $this->store->write("$u/$pot.json", []);
        }
        // Wetter 2023–2025 mit Einstrahlung, dazu ein Klimanormal mit `rad_month`
        $temps = [];
        for ($t = strtotime('2023-01-01 12:00'); $t <= strtotime('2025-12-31 12:00'); $t += 86400) {
            $temps[date('Y-m-d', $t)] = ['avg' => 10.0, 'min' => 5.0, 'max' => 15.0, 'source' => 'archive', 'rad' => self::RAD[(int)date('n', $t)]];
        }
        $this->store->write('temperatures.json', $temps);
        $n = ClimateNormalService::compute(array_map(fn($v) => 10.0, $temps), 51.34, 12.37, ['from' => '1996-01-01', 'to' => '2025-12-31']);
        $n['rad_month'] = array_map(fn($m) => self::RAD[$m] * (int)date('t', mktime(0, 0, 0, $m, 1, 2001)), range(1, 12));
        $n['rad_sd'] = array_map(fn($v) => round(0.08 * $v, 2), $n['rad_month']);
        $n['rad_year_sd'] = 60.0;
        $this->store->write(ClimateNormalService::FILE, $n);
    }

    /**
     * Ein kumulativer Zähler mit Ablesungen an $dates, je Tag $perDay(Tag) kWh.
     *
     * @param list<string> $dates
     */
    private function meter(string $utility, string $id, array $dates, callable $perDay, array $extra = []): array
    {
        $m = $extra + ['id' => $id, 'name' => $id, 'icon' => '', 'created_at' => $dates[0], 'active' => true, 'notes' => '',
            'parent_meter_id' => null, 'meter_group_id' => null,
            'devices' => [['id' => "d_$id", 'serial' => null, 'installed_on' => $dates[0], 'initial_counter' => 0.0,
                           'removed_on' => null, 'final_counter' => null, 'reason' => null]]];
        $this->metersOf[$utility][] = $m;
        $c = 0.0; $prev = null;
        foreach ($dates as $i => $d) {
            if ($prev !== null) for ($t = strtotime("$prev 12:00"); date('Y-m-d', $t) < $d; $t += 86400) $c += $perDay(date('Y-m-d', $t));
            $this->readingsOf[$utility][] = ['id' => sprintf('r_%s_%03d', $id, $i), 'meter_id' => $id, 'date' => $d, 'counter' => round($c, 4),
                'device_id' => "d_$id", 'price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false];
            $prev = $d;
        }
        $this->store->write("$utility/meters.json", $this->metersOf[$utility]);
        $this->store->write("$utility/readings.json", $this->readingsOf[$utility]);
        return $m;
    }

    /** @return list<string> Monatserste von $from bis $to */
    private static function firsts(string $from, string $to): array
    {
        $out = [];
        for ($t = strtotime($from); date('Y-m-d', $t) <= $to; $t = strtotime('+1 month', $t)) $out[] = date('Y-m-d', $t);
        return $out;
    }

    private static function rad(string $d): float
    {
        return self::RAD[(int)substr($d, 5, 2)];
    }

    /** Ladezähler ab $since, monatlich abgelesen bis $to, je Tag CHARGE. */
    private function battery(string $since, string $to): void
    {
        $this->meter('pv_erzeugung', 'm_bat_in', self::firsts($since, $to), fn(string $d) => self::CHARGE, ['role' => 'battery_charge']);
    }

    /** Einspeisung: K × Einstrahlung, vor $since dazu die Ladung. */
    private function feed(array $dates, string $since): array
    {
        return $this->meter('pv_einspeisung', 'm_feed', $dates, fn(string $d) => self::K * self::rad($d) + ($d < $since ? self::CHARGE : 0.0));
    }

    /** Das PV-Modell der Einspeisung am Stichtag, wie der Saldo es rechnet (eingeschaltet). */
    private function feedModel(array $meter, string $asOf): ?array
    {
        return $this->consumption->atDate($asOf, fn() => $this->consumption->pvWeatherModel('pv_einspeisung', $meter,
            $this->consumption->forMeter('pv_einspeisung', $meter), true)['model'] ?? null);
    }

    /** Ohne Speicherzähler: dieselben Ablesungen der Einspeisung, ohne Gerät, das dazukam. */
    private function withoutBattery(): void
    {
        $this->metersOf['pv_erzeugung'] = []; $this->readingsOf['pv_erzeugung'] = [];
        $this->store->write('pv_erzeugung/meters.json', []);
        $this->store->write('pv_erzeugung/readings.json', []);
    }

    // ── Bausteine ───────────────────────────────────────────────────────

    public function testASpanCountsTheChargeOfItsDaysBeforeTheInstallationByCalendarMonth(): void
    {
        // gemessen: April 1 kWh je Tag, Mai 2 kWh je Tag; andere Kalendermonate mit der Tagesrate aller Monate (92 ÷ 61)
        $rates = DeviceArrival::rates([['month' => 4, 'days' => 30, 'kwh' => 30.0], ['month' => 5, 'days' => 31, 'kwh' => 62.0]], 20,
            fn(array $r) => (float)$r['kwh']);
        $flat = 92.0 / 61.0;
        $since = '2024-04-01';
        self::assertEqualsWithDelta(6 * 1.0 + 2 * 2.0, DeviceArrival::batterySpanAmount($rates, '2023-04-25', '2023-05-03', $since), 1e-9,
            '25.04. bis 02.05.: sechs Apriltage, zwei Maitage');
        self::assertEqualsWithDelta(12 * $flat, DeviceArrival::batterySpanAmount($rates, '2024-03-20', '2024-04-10', $since), 1e-9,
            'über den Einbau: nur die zwölf Märztage davor, März ungemessen');
        self::assertSame(0.0, DeviceArrival::batterySpanAmount($rates, '2024-04-01', '2024-05-01', $since), 'ab dem Einbau nichts');
        // ein ganzer Monat und der Monat des Einbaus wie die Monatszeile der Prognose (batteryAmount)
        foreach ([['2023-05', 31, '2024-04-01'], ['2024-05', 31, '2024-05-11'], ['2023-12', 31, '2024-04-01']] as [$ym, $dim, $s]) {
            $to = date('Y-m-d', (int)strtotime("$ym-01 +1 month"));
            self::assertEqualsWithDelta(DeviceArrival::batteryAmount($rates, ['ym' => $ym, 'month' => (int)substr($ym, 5, 2), 'days' => $dim], $s),
                DeviceArrival::batterySpanAmount($rates, "$ym-01", $to, $s), 1e-9, "$ym, Einbau $s");
        }
        self::assertSame(1.0, DeviceArrival::dayRate($rates, 4));
        self::assertEqualsWithDelta($flat, DeviceArrival::dayRate($rates, 12), 1e-12);
    }

    // ── Modell des Saldos ───────────────────────────────────────────────

    public function testTheBalanceLearnsFromTheSameAdjustedQuantitiesAsTheForecast(): void
    {
        $since = '2024-07-01';
        $this->battery($since, '2025-01-01');
        $feed = $this->feed(self::firsts('2023-07-01', '2025-01-01'), $since);
        // die jüngsten zwölf Monate: Januar bis Juni vor dem Einbau, um 2 kWh je Tag bereinigt → überall k′ = K
        $m = $this->feedModel($feed, '2025-01-15');
        self::assertNotNull($m);
        self::assertSame(12, $m['n']);
        self::assertEqualsWithDelta(self::K, $m['k_all'], 1e-6);
        foreach ($m['k'] as $g => $k) self::assertEqualsWithDelta(self::K, $k, 1e-6, "Jahreszeit $g");
        // dieselbe Grundlage: Was das Modell für einen Monat vor dem Einbau rechnet, ist die bereinigte Monatszeile der Prognose
        $rows = $this->consumption->atDate('2025-01-15', fn() => $this->consumption->deviceArrival('pv_einspeisung', $feed,
            $this->consumption->forMeter('pv_einspeisung', $feed)));
        self::assertTrue($rows['adjusted']);
        $byYm = array_column($rows['rows'], null, 'ym');
        foreach (['2024-01' => 31, '2024-03' => 31, '2024-06' => 30] as $ym => $dim) {
            $mo = (int)substr($ym, 5, 2);
            self::assertEqualsWithDelta(self::K * self::RAD[$mo] * $dim, $byYm[$ym]['kwh'], 0.06, "$ym: Prognose");
            self::assertEqualsWithDelta($byYm[$ym]['kwh'], PvWeatherModel::predict($m, $mo, self::RAD[$mo] * $dim, $dim), 0.06, "$ym: Saldo wie Prognose");
        }
    }

    public function testTheBalanceCountsTheHouseholdWithTheBatteryAndTheChargeBeforeIt(): void
    {
        // letzte Ablesung am 01.06. vor dem Einbau am 01.07.; der Speicher misst Juli bis September
        $since = '2024-07-01';
        $this->battery($since, '2024-10-01');
        $feed = $this->feed(self::firsts('2023-01-01', '2024-06-01'), $since);
        $this->contracts->create('pv_einspeisung', ['meter_id' => 'm_feed', 'provider' => 'Netz Musterstadt', 'tariff_name' => 'Vergütung',
            'start' => '2023-01-01', 'end' => null, 'working_prices' => [['from' => '2023-01-01', 'ct_per_kwh' => self::CT]]]);
        $truth = fn(string $from, string $to): float => array_sum(array_map(fn(int $t) => self::K * self::rad(date('Y-m-d', $t))
            + (date('Y-m-d', $t) < $since ? self::CHARGE : 0.0), range(strtotime("$from 12:00"), strtotime("$to 12:00") - 1, 86400)));
        $row = $this->consumption->contractStatus('pv_einspeisung', $feed, '2024-10-15')['contracts'][0];
        self::assertSame('forecast', $row['projection_method']);
        // von Hand: Januar bis Mai gemessen; Juni (vor dem Einbau) K × Einstrahlung + Ladung, ab Juli K × Einstrahlung
        self::assertEqualsWithDelta($truth('2024-01-01', '2025-01-01') * self::CT / 100, $row['projected_end_balance'], 0.05);
        self::assertEqualsWithDelta($truth('2024-01-01', '2024-10-15') * self::CT / 100, $row['current_balance'], 0.05);
        // bis v3.13: k′ aus den ungekürzten Abständen, der Haushalt ohne Speicher auch nach dem Einbau
        $this->consumption->setDeviceArrival(null, false);
        $old = $this->consumption->contractStatus('pv_einspeisung', $feed, '2024-10-15')['contracts'][0];
        self::assertGreaterThan($row['projected_end_balance'] + 5.0, $old['projected_end_balance']);
    }

    public function testWithoutTheSwitchOrWithTooFewMonthsTheSpansStayAsMeasured(): void
    {
        $since = '2024-07-01';
        $this->battery($since, '2025-01-01');
        $feed = $this->feed(self::firsts('2023-07-01', '2025-01-01'), $since);
        self::assertEqualsWithDelta(self::K, $this->feedModel($feed, '2025-01-15')['k_all'], 1e-6);
        // Schalter aus (auf derselben Instanz, das Zwischenergebnis kennt den Schalter): wie ohne Speicherzähler
        $this->consumption->setDeviceArrival(null, false);
        $off = $this->feedModel($feed, '2025-01-15');
        self::assertGreaterThan(self::K + 0.1, $off['k_all']);
        $this->consumption->setDeviceArrival(null, null);
        // zwei gemessene Monate (unter DeviceArrival::MIN_MONTHS): wie ohne Speicherzähler
        $few = $this->feedModel($feed, '2024-09-15');
        $this->withoutBattery();
        self::assertSame($off['k'], $this->feedModel($feed, '2025-01-15')['k']);
        self::assertSame($few['k'], $this->feedModel($feed, '2024-09-15')['k']);
    }

    public function testAnAdjustedSpanNeverGoesBelowZero(): void
    {
        // vor dem Einbau am 01.01.2024 ohne die Ladung eingespeist: Im Dezember 2023 (3 × 0,6 = 1,8 kWh je Tag) ginge die
        // Bereinigung um 2 kWh je Tag unter null; der Abstand zählt dann mit null, statt aus dem Modell zu fallen
        $since = '2024-01-01';
        $this->battery($since, '2024-07-01');
        $feed = $this->meter('pv_einspeisung', 'm_feed', self::firsts('2023-01-01', '2024-07-01'), fn(string $d) => self::K * self::rad($d));
        $m = $this->feedModel($feed, '2024-07-01');
        self::assertNotNull($m);
        self::assertSame(12, $m['n'] + $m['dropped'], 'Juli 2023 bis Juni 2024, auch der Dezember');
    }

    public function testTheGenerationIgnoresTheBattery(): void
    {
        $since = '2024-07-01';
        $this->battery($since, '2025-01-01');
        $gen = $this->meter('pv_erzeugung', 'm_gen', self::firsts('2023-07-01', '2025-01-01'), fn(string $d) => 5.0 * self::rad($d));
        $m = $this->consumption->atDate('2025-01-15', fn() => $this->consumption->pvWeatherModel('pv_erzeugung', $gen,
            $this->consumption->forMeter('pv_erzeugung', $gen), true)['model']);
        self::assertEqualsWithDelta(5.0, $m['k_all'], 1e-6, 'die Erzeugung kennt keine Ladung');
        self::assertSame(18, $m['n'], 'alle Abstände, nicht nur die jüngsten zwölf Monate');
    }

    // ── Doku ────────────────────────────────────────────────────────────

    /** Die Doku sagt, dass der Saldo der Einspeisung dieselbe Bereinigung nimmt, solange beide Schalter an sind. */
    public function testTheDocumentationStatesTheSameBasis(): void
    {
        $on = DeviceArrival::BATTERY_FEED_ENABLED && PvWeatherModel::FEED_SALDO_ENABLED;
        $want = [
            'docs/verstehen/12-pv.md' => $on ? 'rechnet der Saldo der Einspeisung auf derselben Grundlage' : 'kennt die Bereinigung nicht',
            'docs/en/verstehen/12-pv.md' => $on ? 'the feed-in balance uses the same basis' : 'does not know the adjustment',
        ];
        foreach ($want as $file => $phrase) {
            $text = (string)file_get_contents(dirname(__DIR__, 3) . "/$file");
            $pos = strpos($text, '<!-- doc-claim: battery-arrival -->');
            self::assertNotFalse($pos, "$file: Abschnitt fehlt");
            $end = strpos($text, "\n---", $pos);
            $part = (string)preg_replace('/\s+/u', ' ', substr($text, $pos, $end === false ? null : $end - $pos));
            self::assertStringContainsString($phrase, $part, $file);
        }
    }
}
