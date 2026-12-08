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
 * v3.14.0 (Paket D3, E20) — `members_missing` steht in den Monatszeilen der Gruppe (ConsumptionService::forMeter) und
 * kommt mit einem Treffer des Ergebnis-Caches zurück: kalt, warm und ohne Cache dieselben Zeilen. Aufbau wie
 * PriceMissingDaysCacheTest (jede „Anfrage“ eine neue App, Uhr des Caches zehn Sekunden vor), im eigenen Prozess.
 *
 * Erfunden: Doppeltarifzähler als Gruppe, HT 4 und NT 2 kWh am Tag von Januar bis Juni 2025, NT zuletzt am 01.05.
 * abgelesen (Mai und Juni ohne NT).
 */
#[CoversClass(ConsumptionService::class)]
#[RunClassInSeparateProcess]
final class GroupMembersMissingCacheTest extends TestCase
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
        $tmp = sys_get_temp_dir() . '/et-d3-' . bin2hex(random_bytes(5));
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
        return $app->consumption->forMeter('strom', (array)$app->meters->groupTarget('strom', 'g_strom_dt'), null, '2025-07-15');
    }

    public function testTheMarkerComesBackWithAHit(): void
    {
        $setup = $this->container();
        $setup->settings->set(['active_utilities' => ['strom']]);
        $dev = fn(string $id) => [['id' => $id, 'serial' => null, 'installed_on' => '2024-01-01', 'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null]];
        $meter = fn(string $id, string $name) => ['id' => $id, 'name' => $name, 'icon' => '', 'created_at' => '2024-01-01', 'active' => true, 'notes' => '',
            'meter_group_id' => 'g_strom_dt', 'devices' => $dev("d_$id")];
        $setup->store->write('strom/meters.json', [$meter('m_strom_ht', 'HT'), $meter('m_strom_nt', 'NT')]);
        $setup->store->write('strom/meter_groups.json', [['id' => 'g_strom_dt', 'name' => 'Doppeltarif', 'created_at' => '2024-01-01']]);
        $readings = [];
        foreach (['m_strom_ht' => [4.0, 7], 'm_strom_nt' => [2.0, 5]] as $id => [$rate, $n]) {
            $c = 0.0;
            for ($i = 0, $d = new \DateTimeImmutable('2025-01-01'); $i < $n; $i++, $d = $d->modify('first day of next month')) {
                $readings[] = ['id' => "r_{$id}_$i", 'meter_id' => $id, 'date' => $d->format('Y-m-d'), 'counter' => $c, 'device_id' => "d_$id",
                    'price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false];
                $c += $rate * (int)$d->format('t');
            }
        }
        $setup->store->write('strom/readings.json', $readings);
        $this->container();   // die erste Anfrage nach dem Schreiben hebt die Daten (schreibt): danach gilt der Cache

        $first = $this->app(true);
        $cold = self::rows($first);
        self::assertGreaterThan(0, $first->results->stats()['stored'], 'gemerkt');
        $marked = array_values(array_map(fn($r) => $r['ym'], array_filter($cold, fn($r) => isset($r['members_missing']))));
        self::assertSame(['2025-05', '2025-06'], $marked, 'Voraussetzung: Mai und Juni ohne NT');

        $second = $this->app(true);
        $warm = self::rows($second);
        self::assertSame(0, $second->results->stats()['misses'], 'aus dem Cache');
        self::assertSame($cold, $warm, 'warm dieselben Zeilen');
        self::assertSame($cold, self::rows($this->app(false)), 'ohne Cache dieselben Zeilen');
    }
}
