<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\App;
use Energietracker\Services\ConsumptionService;
use Energietracker\Storage\ResultCache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunClassInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 (Paket D4b) — Die Tage ohne Preis am Vertragsstatus und am Abrechnungsjahr (samt Monatszeilen) kommen aus den
 * Zeilen und Tagesabschnitten von forMeter (ConsumptionService::priceMissingDaysWithin): Mit einem Treffer des
 * Ergebnis-Caches sind sie dieselben wie kalt und ohne Cache. Aufbau wie PriceMissingDaysCacheTest, im eigenen Prozess.
 *
 * Erfunden: Gas, 10 kWh je m³, 90 m³ je Monat ab 01.01.2025, Vertrag ab 01.01.2025, Arbeitspreis 11 ct erst ab 15.01.2026,
 * Stichtag 10.01. (das Abrechnungsjahr ab 10.01.2026 enthält 5 der 14 Tage ohne Preis).
 */
#[CoversClass(ConsumptionService::class)]
#[RunClassInSeparateProcess]
final class PriceMissingDaysBalanceCacheTest extends TestCase
{
    private const DAY = '2026-11-13';
    private string $dir;
    /** @var list<App> */
    private array $apps = [];
    /** @var array<string,string|false> */
    private array $env = [];

    protected function setUp(): void
    {
        foreach (['ET_CACHE', 'ET_WEATHER', 'ET_LOG_DEST'] as $k) $this->env[$k] = getenv($k);
        putenv('ET_CACHE');
        putenv('ET_WEATHER=off');
        putenv('ET_LOG_DEST=null');
        $tmp = sys_get_temp_dir() . '/et-d4b-' . bin2hex(random_bytes(5));
        mkdir($tmp, 0755, true);
        $this->dir = realpath($tmp) ?: $tmp;
    }

    protected function tearDown(): void
    {
        foreach ($this->apps as $prev) (new \ReflectionProperty(App::class, 'writeLock'))->getValue($prev)->release();
        $this->apps = [];
        foreach ($this->env as $k => $v) putenv($v === false ? $k : "$k=$v");
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    private function container(): App
    {
        foreach ($this->apps as $prev) (new \ReflectionProperty(App::class, 'writeLock'))->getValue($prev)->release();
        $level = ob_get_level();
        try {
            $app = new App($this->dir);
        } finally {
            while (ob_get_level() > $level) ob_end_clean();
        }
        restore_error_handler();
        restore_exception_handler();
        $this->apps[] = $app;
        return $app;
    }

    private function app(bool $cache): App
    {
        $app = $this->container();
        $c = $cache ? new ResultCache($app->store, dirname(__DIR__, 3), static fn(): float => microtime(true) + 10.0) : null;
        $app->results = $c;
        $app->consumption->attachResultCache($c);
        return $app;
    }

    /** Vertragsstatus und Abrechnungsjahre mit Monatszeilen, wie die Ansichten sie lesen. */
    private static function views(App $app): array
    {
        $m = (array)$app->meters->get('gas', 'm_gas');
        return ['status' => $app->consumption->contractStatus('gas', $m, self::DAY),
                'periods' => $app->billingPeriods->forTarget('gas', $m, true, self::DAY)['periods']];
    }

    public function testTheDaysComeBackWithAHit(): void
    {
        $setup = $this->container();
        $setup->settings->set(['gas_conversion_factors' => [['from' => null, 'kwh_per_m3' => 10.0]], 'active_utilities' => ['gas'],
            'billing_cycle_anchor_gas' => '01-10']);
        $setup->store->write('gas/meters.json', [['id' => 'm_gas', 'name' => 'Heizraum', 'icon' => '', 'created_at' => '2020-01-01', 'active' => true, 'notes' => '',
            'devices' => [['id' => 'd_gas', 'serial' => null, 'installed_on' => '2020-01-01', 'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null]]]]);
        $readings = [];
        for ($i = 0, $d = new \DateTimeImmutable('2025-01-01'); $d->format('Y-m-d') <= '2026-09-01'; $i++, $d = $d->modify('+1 month')) {
            $readings[] = ['id' => "r_$i", 'meter_id' => 'm_gas', 'date' => $d->format('Y-m-d'), 'counter' => 90.0 * $i, 'device_id' => 'd_gas',
                'price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false];
        }
        $setup->store->write('gas/readings.json', $readings);
        $setup->contracts->create('gas', ['meter_id' => 'm_gas', 'provider' => 'Gaswerk Musterstadt', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2026-01-15', 'ct_per_kwh' => 11.0]], 'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 12.0]],
            'advance_payments' => [['from' => '2025-01-01', 'amount_eur' => 75.0]]]);
        $this->container();   // die erste Anfrage nach dem Schreiben hebt die Daten (schreibt): danach gilt der Cache

        $first = $this->app(true);
        $cold = self::views($first);
        self::assertGreaterThan(0, $first->results->stats()['stored'], 'gemerkt');
        self::assertSame(5, $cold['status']['contracts'][0]['price_missing_days'] ?? null, 'Voraussetzung: 5 Tage im Saldo');
        $running = array_values(array_filter($cold['periods'], fn($p) => $p['from'] === '2026-01-10'))[0];
        self::assertSame([5, 5], [$running['price_missing_days'] ?? null, $running['months'][0]['price_missing_days'] ?? null], 'Voraussetzung: Periode und Januar');

        $second = $this->app(true);
        $warm = self::views($second);
        self::assertSame(0, $second->results->stats()['misses'], 'aus dem Cache');
        self::assertSame($cold, $warm, 'warm dieselben Tage');
        self::assertSame($cold, self::views($this->app(false)), 'ohne Cache dieselben Tage');
    }
}
