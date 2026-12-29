<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\App;
use Energietracker\Services\DemoService;
use Energietracker\Services\IngestHold;
use Energietracker\Services\IngestService;
use Energietracker\Services\IntervalService;
use Energietracker\Support\FieldRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunClassInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.1 (#160) — „Zum Stand davor“ mit vielen zurückgehaltenen Ständen, gemessen am Aufwand statt an der Uhr: Jede Datei
 * wird einmal geschrieben, jede Ablesung einmal geprüft, eine Viertelstundenreihe einmal durchgesehen, egal wie viele
 * Stände warten. Bis v3.15.0 prüfte die App nach jedem Stand alle Ablesungen neu (n mal n) und ging je Stand mehrfach
 * durch alle Plätze der Reihe. Das Ergebnis bleibt das des gewohnten Wegs: ein Stand nach dem anderen.
 */
#[CoversClass(DemoService::class)]
#[CoversClass(IngestService::class)]
#[CoversClass(IntervalService::class)]
#[RunClassInSeparateProcess]
final class DemoLeaveEffortTest extends TestCase
{
    /** @var list<string> */
    private array $dirs = [];
    /** @var list<App> */
    private array $apps = [];
    /** @var array<string,string|false> */
    private array $env = [];

    protected function setUp(): void
    {
        foreach (['ET_CACHE' => 'off', 'ET_WEATHER' => 'off', 'ET_MARKET_PRICES' => 'off', 'ET_LOG_DEST' => 'null'] as $k => $v) {
            $this->env[$k] = getenv($k);
            putenv("$k=$v");
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->apps as $a) (new \ReflectionProperty(App::class, 'writeLock'))->getValue($a)->release();
        foreach ($this->env as $k => $v) putenv($v === false ? $k : "$k=$v");
        foreach ($this->dirs as $d) exec('rm -rf ' . escapeshellarg($d));
    }

    private function app(string $dir): App
    {
        $level = ob_get_level();
        try {
            $app = new App($dir);
        } finally {
            while (ob_get_level() > $level) ob_end_clean();
        }
        restore_error_handler();
        restore_exception_handler();
        $app->store->setWriteGuard(null);   // mehrere Installationen in einem Prozess
        return $this->apps[] = $app;
    }

    /** Ein Haus mit Strom (`$existing` tägliche Stände) und Gas, Kennungen fest. @return array{0:App, 1:string} */
    private function house(int $existing): array
    {
        $dir = sys_get_temp_dir() . '/et-aufwand-' . bin2hex(random_bytes(5));
        mkdir($dir, 0755, true);
        $dir = realpath($dir) ?: $dir;
        $this->dirs[] = $dir;
        $app = $this->app($dir);
        foreach (['strom', 'gas'] as $u) {
            $app->store->write("$u/meters.json", [['id' => "m_$u", 'name' => $u, 'icon' => '', 'created_at' => '2020-01-01', 'active' => true, 'notes' => '', 'external_id' => "sensor.$u",
                'parent_meter_id' => null, 'meter_group_id' => null, 'baseline_events' => [],
                'devices' => [['id' => "d_$u", 'serial' => null, 'installed_on' => '2020-01-01', 'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null]]]]);
        }
        $rows = [];
        for ($i = 0; $i < $existing; $i++) $rows[] = ['date' => date('Y-m-d', strtotime("2020-01-01 +$i days")), 'counter' => $i * 0.5];
        $app->readings->upsertMany('strom', 'm_strom', $rows, 'csv');
        $app->settings->set(['setup_pending' => false]);
        return [$app, $dir];
    }

    /** @return list<array<string,mixed>> Stände, wie Home Assistant sie schickt */
    private static function readings(string $form, int $n): array
    {
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $out[] = ['utility' => 'strom', 'meter' => 'sensor.strom', 'value' => round(5000 + $i * 0.137, 3)]
                + ($form === 'days' ? ['date' => date('Y-m-d', strtotime("2021-01-01 +$i days"))] : ['timestamp' => gmdate('Y-m-d\TH:i:s\Z', 1742425200 + 900 * $i + 40)]);
        }
        return $out;
    }

    /** @return array{writes:int, checked:int, scans:int} Aufwand des Verlassens */
    private function leave(int $existing, array $readings): array
    {
        [$app, $dir] = $this->house($existing);
        $app->demo->import(true, null, 'mieterin');
        $app->store->write(IngestHold::FILE, array_map(fn($r) => ['received_at' => '2026-12-01T00:00:00+01:00', 'input' => $r], $readings));
        FieldRules::reset();
        $app = $this->app($dir);   // wie eine eigene Anfrage
        $writes = $app->store->diskWrites();
        $scans = $app->intervals->scans();
        $held = $app->demo->leave('before')['held'];
        self::assertSame(['total' => count($readings), 'applied' => count($readings), 'failed' => 0], $held);
        return ['writes' => $app->store->diskWrites() - $writes, 'checked' => FieldRules::checked(), 'scans' => $app->intervals->scans() - $scans];
    }

    /** @return array<string, array{0:string}> */
    public static function forms(): array
    {
        return ['ein Stand je Tag' => ['days'], 'Viertelstunden' => ['quarters']];
    }

    #[DataProvider('forms')]
    public function testTheEffortDoesNotGrowWithTheSquareOfTheReadings(string $form): void
    {
        $few = $this->leave(50, self::readings($form, 100));
        $many = $this->leave(50, self::readings($form, 1200));   // drei Stapel des Ingest (BULK_MAX 500)
        self::assertSame($few['writes'], $many['writes'], 'jede Datei einmal, nicht je Stapel und schon gar nicht je Stand');
        self::assertLessThanOrEqual(1, $many['scans'], 'die Reihe einmal durchgesehen');
        self::assertLessThan(3 * 1250 + 500, $many['checked'], 'jede Ablesung höchstens beim Lesen, Anlegen und Ändern geprüft');
        // ein Haus mit langem Bestand: Er kommt einmal dazu, nicht je Stand
        $long = $this->leave(2000, self::readings($form, 100));
        self::assertLessThan($few['checked'] + 3 * 2000, $long['checked'], 'der Bestand wird nicht je Stand neu geprüft');
    }

    /**
     * Dasselbe Ergebnis wie ein Stand nach dem anderen, jeder in einer eigenen Anfrage: Ankunft gemischt (auch über die
     * Grenze der Stapel), Ersetzen am selben Tag, Rückgang unter Verdacht, Abgewiesenes, zwei Zähler, Mitternacht.
     */
    public function testTheResultIsTheOneOfReadingAfterReading(): void
    {
        mt_srand(160);
        $held = [];
        for ($i = 0; $i < 620; $i++) {
            $u = $i % 3 ? 'strom' : 'gas';
            $x = ['utility' => $u, 'meter' => "sensor.$u", 'value' => round(3000 + $i * 0.21, 3), 'timestamp' => gmdate('Y-m-d\TH:i:s\Z', 1742425200 + 1700 * $i)];
            switch ($i % 13) {
                case 3: $x['value'] = 12.5; break;                          // Rückgang
                case 5: $x['meter'] = 'sensor.unbekannt'; break;            // abgewiesen
                case 7: $x['value'] = -1; break;                            // abgewiesen
                case 9: unset($x['timestamp']); $x['date'] = date('Y-m-d', 1742425200 + 1700 * $i); break;
                case 11: $x['day'] = 'midnight'; break;
            }
            $held[] = $x;
        }
        // ein Stück aus dem hinteren Stapel kommt zuerst an
        $held = [...array_slice($held, 540), ...array_slice($held, 0, 540)];

        [$one, $oneDir] = $this->house(30);
        $one->demo->import(true, null, 'mieterin');
        $one->store->write(IngestHold::FILE, array_map(fn($r) => ['received_at' => '2026-12-01T00:00:00+01:00', 'input' => $r], $held));
        $left = $this->app($oneDir)->demo->leave('before')['held'];

        [, $twoDir] = $this->house(30);
        $applied = $failed = 0;
        foreach (array_chunk($held, IngestService::BULK_MAX) as $chunk) {
            // die Reihenfolge des Stapels (nach Art, Zähler, Tag und Uhrzeit), aber jeder Stand für sich gelesen und geschrieben
            usort($chunk, fn($a, $b) => [$a['utility'], $a['meter'], $a['date'] ?? substr($a['timestamp'], 0, 10), isset($a['timestamp']) ? strtotime($a['timestamp']) : 0]
                <=> [$b['utility'], $b['meter'], $b['date'] ?? substr($b['timestamp'], 0, 10), isset($b['timestamp']) ? strtotime($b['timestamp']) : 0]);
            foreach (array_chunk($chunk, 40) as $part) {
                $app = $this->app($twoDir);
                foreach ($part as $x) {
                    FieldRules::reset();
                    try {
                        if (in_array($app->ingest->ingest($x)['status'], ['created', 'updated'], true)) $applied++;
                    } catch (\InvalidArgumentException) {
                        $failed++;
                    }
                }
            }
        }
        self::assertGreaterThan(50, $failed, 'Vorbedingung: Abgewiesenes ist dabei');
        self::assertSame(['total' => 620, 'applied' => $applied, 'failed' => $failed], $left);
        $files = fn(string $dir): array => [
            'strom' => self::plain($dir, 'strom/readings.json'), 'gas' => self::plain($dir, 'gas/readings.json'),
            'index' => self::plain($dir, IntervalService::INDEX),
            'reihe strom' => self::plain($dir, 'intervals/' . IntervalService::energyId('strom', 'm_strom', 2025) . '.json'),
            'reihe gas' => self::plain($dir, 'intervals/' . IntervalService::energyId('gas', 'm_gas', 2025) . '.json'),
            'verlauf' => self::plain($dir, 'activity.json'),
        ];
        [$a, $b] = [$files($oneDir), $files($twoDir)];
        self::assertContains(true, array_column($a['strom'], 'is_suspect'), 'Vorbedingung: ein Stand unter Verdacht');
        foreach ($a as $name => $content) self::assertSame($b[$name], $content, $name);
    }

    /** Inhalt ohne zufällige Kennungen und Zeitpunkte von jetzt */
    private static function plain(string $dir, string $file): mixed
    {
        $raw = is_file("$dir/$file") ? (string)file_get_contents("$dir/$file") : '[]';
        $raw = preg_replace(['/"\d{8}-[0-9a-f]{8}"/', '/"(updated_at|recorded_at)": ?"[^"]+"/', '/act_[0-9a-f]{12}/'], ['"id"', '"$1":"jetzt"', 'act'], $raw);
        return json_decode((string)$raw, true);
    }
}
