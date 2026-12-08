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
 * v3.14.0 (E22) — `price_missing_days` steht in den Monatszeilen (ConsumptionService::forMeter) und kommt mit einem Treffer
 * des Ergebnis-Caches zurück: kalt, warm und ohne Cache dieselben Zeilen. Aufbau wie ConsumptionResultCacheTest (jede
 * „Anfrage“ eine neue App, Uhr des Caches zehn Sekunden vor), im eigenen Prozess.
 *
 * Erfunden: Gas, 10 kWh je m³, 90 m³ je Monat von Januar bis Juni 2026, Arbeitspreis 11 ct ab 15.03.2026.
 */
#[CoversClass(ConsumptionService::class)]
#[RunClassInSeparateProcess]
final class PriceMissingDaysCacheTest extends TestCase
{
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
        $tmp = sys_get_temp_dir() . '/et-d4-' . bin2hex(random_bytes(5));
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

    /** @return list<array<string,mixed>> */
    private static function rows(App $app): array
    {
        return $app->consumption->forMeter('gas', (array)$app->meters->get('gas', 'm_gas'), null, '2026-08-01');
    }

    public function testThePartialMonthComesBackWithAHit(): void
    {
        $setup = $this->container();
        $setup->settings->set(['gas_conversion_factors' => [['from' => null, 'kwh_per_m3' => 10.0]], 'active_utilities' => ['gas']]);
        $setup->store->write('gas/meters.json', [['id' => 'm_gas', 'name' => 'Heizraum', 'icon' => '', 'created_at' => '2020-01-01', 'active' => true, 'notes' => '',
            'devices' => [['id' => 'd_gas', 'serial' => null, 'installed_on' => '2020-01-01', 'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null]]]]);
        $readings = [];
        foreach (range(1, 7) as $i => $m) {
            $readings[] = ['id' => "r_$i", 'meter_id' => 'm_gas', 'date' => sprintf('2026-%02d-01', $m), 'counter' => 90.0 * $i, 'device_id' => 'd_gas',
                'price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false];
        }
        $setup->store->write('gas/readings.json', $readings);
        $setup->contracts->create('gas', ['meter_id' => 'm_gas', 'provider' => 'Gaswerk Musterstadt', 'start' => '2026-01-01',
            'working_prices' => [['from' => '2026-03-15', 'ct_per_kwh' => 11.0]], 'base_prices' => [['from' => '2026-01-01', 'eur_per_month' => 12.0]],
            'advance_payments' => [['from' => '2026-01-01', 'amount_eur' => 75.0]]]);
        $this->container();   // die erste Anfrage nach dem Schreiben hebt die Daten (schreibt): danach gilt der Cache

        $first = $this->app(true);
        $cold = self::rows($first);
        self::assertGreaterThan(0, $first->results->stats()['stored'], 'gemerkt');
        $march = array_values(array_filter($cold, fn($r) => $r['ym'] === '2026-03'))[0];
        self::assertSame(14, $march['price_missing_days'] ?? null, 'Voraussetzung: der März ist ein Teilmonat');

        $second = $this->app(true);
        $warm = self::rows($second);
        self::assertSame(0, $second->results->stats()['misses'], 'aus dem Cache');
        self::assertSame($cold, $warm, 'warm dieselben Zeilen');
        self::assertSame($cold, self::rows($this->app(false)), 'ohne Cache dieselben Zeilen');
    }
}
