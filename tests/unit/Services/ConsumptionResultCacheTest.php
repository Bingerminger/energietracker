<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\App;
use Energietracker\Config\Utilities;
use Energietracker\Services\ConsumptionService;
use Energietracker\Storage\ResultCache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunClassInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 (N1006, Paket B1) — ConsumptionService::forMeter über Anfragen gemerkt (ResultCache).
 *
 * 1. **Ein Treffer ergibt denselben Zustand wie die Rechnung**, an allen Beispielhaushalten, am unordentlichen und am
 *    Rand-Haushalt: dieselben Zeilen in beiden Läufen (nach dem Wetter, nach Tagen), mit anderer Heizgrenze und an einem
 *    Stichtag; dazu, was forMeter() nebenbei herstellt und andere später lesen (Raster der Heizgrenze, Tagesabschnitte,
 *    Warnungen der Ablesungen, Merker „Verteilung ändert nichts“). Fehlte etwas davon, rechneten Heizgrenze-Vorschlag,
 *    amountBetween() und die Warnungen still mit leeren Daten.
 * 2. **Jede Schreibung, die eine Eingabe ändert, macht ihn ungültig:** Ablesung (neu, geändert, gelöscht), Vertrag,
 *    Einstellung, Temperatur, Zäsur, Zählertausch, Sicherung einspielen, Rückgängig. Die Antwort danach gleicht der
 *    ohne Cache.
 * 3. Teile des Schlüssels: Sprache, Stichtag, Lauf nach Tagen; kein Merken nach dem ersten Schreiben der Anfrage, mit
 *    übersteuerten Schaltern oder nach einem abgebrochenen Zyklus.
 *
 * Jede „Anfrage“ ist eine neue App mit eigenem Store (wie ein eigener Prozess); alle bleiben bis zum Ende des Tests am
 * Leben, damit die je Prozess gemerkte Sicht der Dateien (FieldRules::view, Schlüssel mit spl_object_id) keine Kennung
 * einer früheren Anfrage wiederfindet. Die Uhr des Caches steht zehn Sekunden vor: Die eben geschriebenen Daten gelten
 * als alt genug (ResultCache::SETTLE_SECONDS); die echte Uhr prüft ResultCacheProcessTest.
 *
 * In einem eigenen Prozess: App::__construct setzt, was zur Anfrage gehört (Zeitzone, Einstellungen von PHP, statische
 * Rückrufe von Response, ErrorHandler, HomeTls mit der letzten App). Das bleibt so nicht im Prozess der übrigen Tests.
 */
#[CoversClass(ConsumptionService::class)]
#[CoversClass(ResultCache::class)]
#[RunClassInSeparateProcess]
final class ConsumptionResultCacheTest extends TestCase
{
    private const DAY = '2026-06-15';
    private string $dir;
    /** @var list<App> */
    private array $apps = [];
    /** @var array<string,string|false> Umgebung vor dem Test */
    private array $env = [];

    protected function setUp(): void
    {
        foreach (['ET_CACHE', 'ET_WEATHER', 'ET_LOG_DEST'] as $k) $this->env[$k] = getenv($k);
        putenv('ET_CACHE');
        putenv('ET_WEATHER=off');
        putenv('ET_LOG_DEST=null');
        $tmp = sys_get_temp_dir() . '/et-b1-' . bin2hex(random_bytes(5));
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

    /**
     * Der Container wie in einer Anfrage, ohne dessen Fehlerbehandlung: App::__construct installiert sie für die Anfrage
     * (Ausgabepuffer, Fehler- und Ausnahmebehandlung, ErrorHandler::install); hier gehört sie PHPUnit.
     */
    private function container(): App
    {
        // die Anfragen davor sind zu Ende: ihre Schreibsperre ist frei (wie am Ende eines Prozesses)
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

    /** Eine Anfrage: neue App, Cache mit vorgestellter Uhr (oder ohne). */
    private function app(bool $cache = true, ?string $lang = null): App
    {
        $app = $this->container();
        $c = $cache ? new ResultCache($app->store, dirname(__DIR__, 3), static fn(): float => microtime(true) + 10.0) : null;
        $app->results = $c;
        $app->consumption->attachResultCache($c);
        if ($lang !== null) $app->i18n->setLocale($lang);
        return $app;
    }

    private function load(string $hh): void
    {
        $root = dirname(__DIR__, 3);
        $app = $this->container();
        if ($hh === 'messy' || $hh === 'edge') {
            $h = json_decode((string)file_get_contents("$root/tests/fixtures/" . ($hh === 'messy' ? 'messy' : 'edge') . '-household/household.json'), true, 512, JSON_THROW_ON_ERROR);
            $app->store->write('settings.json', $h['settings']);
            $app->store->write('temperatures.json', $h['temperatures']);
            foreach (['gas', 'strom', 'wasser'] as $u) foreach (['meters', 'readings', 'contracts'] as $pot) $app->store->write("$u/$pot.json", []);
            foreach ($h['utilities'] as $u => $pots) foreach ($pots as $pot => $rows) $app->store->write("$u/$pot.json", $rows);
            if (isset($h['tenancies'])) $app->store->write('tenancies.json', $h['tenancies']);
            return;
        }
        $file = $hh === 'demo' ? "$root/demo-data/energietracker-demo-backup.json" : "$root/demo-data/personas/$hh.json";
        $app->backups->import(json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR), false, true);
        // die erste Anfrage nach dem Einspielen hebt die Daten auf das Schema der App (schreibt): danach gilt der Cache
        $this->container();
    }

    /**
     * Was die Ansichten von forMeter() lesen, für jeden Zähler und jede Gruppe.
     *
     * @return array<string,mixed>
     */
    private function compute(App $app): array
    {
        $c = $app->consumption;
        $out = [];
        foreach (Utilities::keys() as $u) {
            $targets = $app->meters->list($u);
            foreach ($app->meters->listGroups($u) as $g) if (($t = $app->meters->groupTarget($u, (string)$g['id'])) !== null) $targets[] = $t;
            foreach ($targets as $m) {
                $k = "$u/" . $m['id'];
                $out[$k] = $c->forMeter($u, $m);
                $out["$k nach Tagen"] = $c->withoutDistribution(fn() => $c->forMeter($u, $m));
                $out["$k am Stichtag"] = $c->forMeter($u, $m, null, self::DAY);
                $out["$k Warnungen"] = $c->readingWarnings($u, $m);
                $out["$k Menge 2025"] = $c->amountBetween($u, $m, '2025-01-01', '2026-01-01');
                if (Utilities::isHgtRelevant($u)) {
                    $out["$k Heizgrenze 16"] = $c->forMeter($u, $m, 16.0);
                    $out["$k Vorschlag"] = $c->heatLimitSuggestion($u, $m);
                }
                if (Utilities::hasContracts($u) && Utilities::isCumulative($u)) {
                    try { $out["$k Saldo"] = $c->contractStatus($u, $m, self::DAY); } catch (\Throwable $e) { $out["$k Saldo"] = get_class($e); }
                }
            }
        }
        $s = $app->summary->build(null, null, self::DAY);
        unset($s['instance_id'], $s['generated_at']);
        $out['Übersicht'] = $s;
        return $out;
    }

    /** @return array<string,array<array-key,mixed>> die Zwischenergebnisse, die forMeter() herstellt */
    private static function state(App $app): array
    {
        $r = new \ReflectionObject($app->consumption);
        $out = [];
        foreach (['forMeterMemo', 'hddGridMemo', 'coverageMemo', 'readingWarnings', 'readingWarningsGen', 'distributionNeutral'] as $p) {
            $out[$p] = $r->getProperty($p)->getValue($app->consumption);
        }
        return $out;
    }

    /**
     * Gleich oder die erste Stelle, an der es abweicht: Der Vergleich großer Ergebnisse über assertSame ließe PHPUnit bei
     * einer Abweichung minutenlang einen Unterschied der ganzen Arrays bilden (Gegenproben).
     */
    private static function same(mixed $expected, mixed $actual, string $message): void
    {
        self::assertTrue($expected === $actual, $expected === $actual ? '' : $message . ': ' . self::firstDiff($expected, $actual, ''));
    }

    private static function firstDiff(mixed $a, mixed $b, string $path): string
    {
        if (is_array($a) && is_array($b)) {
            foreach ($a + $b as $k => $_) {
                if (!array_key_exists($k, $a) || !array_key_exists($k, $b)) return "$path/$k fehlt auf einer Seite";
                if ($a[$k] !== $b[$k]) return self::firstDiff($a[$k], $b[$k], "$path/$k");
            }
            return "$path: andere Reihenfolge der Schlüssel";
        }
        return "$path: " . substr(var_export($a, true), 0, 160) . ' ≠ ' . substr(var_export($b, true), 0, 160);
    }

    /** @return array<string,array{0:string}> */
    public static function households(): array
    {
        $out = [];
        foreach (['demo', 'eigenheim-klassisch', 'eigenheim-modern', 'etw-fernwaerme', 'mieterin', 'messy', 'edge'] as $h) $out[$h] = [$h];
        return $out;
    }

    #[DataProvider('households')]
    public function testAHitLeavesTheSameStateAsTheComputation(string $hh): void
    {
        $this->load($hh);
        $first = $this->app();
        $computed = $this->compute($first);
        $stored = $first->results->stats();
        self::assertGreaterThan(0, $stored['stored'], "$hh: gemerkt");
        self::assertSame(0, $stored['skipped'], "$hh: nichts übersprungen");
        // die Zeilen kompakt (ResultCache::packRows: Schlüssel je Form einmal, sonst läge ein Treffer über der Rechnung)
        $packed = 0;
        foreach (glob($this->dir . '/cache/r*.json') ?: [] as $f) {
            $v = json_decode((string)file_get_contents($f), true)['value'] ?? [];
            if (isset($v['rows']['forms'])) $packed++;
            else self::assertSame([], $v['rows']['plain'] ?? null, "$hh: ungepackte Zeilen in " . basename($f));
        }
        self::assertGreaterThan(0, $packed);

        $second = $this->app();
        $hit = $this->compute($second);
        $stats = $second->results->stats();
        self::assertSame(0, $stats['misses'], "$hh: jede Rechnung aus dem Cache");
        self::assertGreaterThan(0, $stats['hits']);
        self::same($computed, $hit, "$hh: dieselben Antworten");
        // derselbe Zustand: Alles, was der Treffer hergestellt hat, gleicht der Rechnung (die Rechnung kennt dazu noch
        // die Zwischenergebnisse innerer Zähler, die der Treffer nicht braucht)
        $a = self::state($first);
        $b = self::state($second);
        foreach ($b as $prop => $entries) {
            if ($a[$prop] !== []) self::assertNotSame([], $entries, "$hh: {$prop} fehlt nach dem Treffer");
            foreach ($entries as $key => $value) {
                self::assertArrayHasKey($key, $a[$prop], "$hh: {$prop} „{$key}“ gibt es nach der Rechnung nicht");
                self::same($a[$prop][$key], $value, "$hh: {$prop} „{$key}“");
            }
        }
        // ohne Cache dieselben Antworten (der Cache ändert keine Zahl); die Anfragen davor geben ihren Speicher frei
        // (ohne Schreiben dazwischen findet FieldRules::view auch bei einer wiederverwendeten Kennung denselben Inhalt)
        unset($first, $second, $a, $b, $hit);
        foreach ($this->apps as $prev) (new \ReflectionProperty(App::class, 'writeLock'))->getValue($prev)->release();
        $this->apps = [];
        self::same($computed, $this->compute($this->app(false)), "$hh: wie ohne Cache");
    }

    /** @return array<string,array{0:string}> die Schreibwege mit Namen (im eigenen Prozess lassen sich keine Closures übergeben) */
    public static function writes(): array
    {
        $out = [];
        foreach (array_keys(self::writePaths()) as $name) $out[$name] = [$name];
        return $out;
    }

    /** @return array<string,\Closure(App):void> */
    private static function writePaths(): array
    {
        $gas = static fn(App $a): array => $a->meters->list('gas')[0];
        $last = static function (App $a) use ($gas): array {
            $list = $a->readings->list('gas', (string)$gas($a)['id']);
            usort($list, fn($x, $y) => strcmp((string)$x['date'], (string)$y['date']));
            return end($list);
        };
        return [
            'Ablesung neu' => static function (App $a) use ($gas, $last): void {
                $a->readings->create('gas', ['meter_id' => $gas($a)['id'], 'date' => date('Y-m-d', strtotime((string)$last($a)['date'] . ' +20 days')),
                    'counter' => (float)$last($a)['counter'] + 180.0]);
            },
            'Ablesung geändert' => static function (App $a) use ($last): void {
                $r = $last($a);
                $a->readings->update('gas', (string)$r['id'], ['counter' => (float)$r['counter'] + 25.0]);
            },
            'Ablesung gelöscht' => static fn(App $a) => $a->readings->delete('gas', (string)$last($a)['id']),
            'Vertrag' => static function (App $a) use ($gas): void {
                $c = $a->contracts->list('gas', (string)$gas($a)['id'])[0];
                $wp = $c['working_prices'];
                $wp[count($wp) - 1]['ct_per_kwh'] = (float)$wp[count($wp) - 1]['ct_per_kwh'] + 1.5;
                $a->contracts->update('gas', (string)$c['id'], ['working_prices' => $wp]);
            },
            'Einstellung' => static fn(App $a) => $a->settings->set(['hdd_base_temp' => 13.0, 'co2_gas' => 250]),
            'Temperatur' => static function (App $a): void {
                foreach (['2024-01', '2024-02', '2025-01'] as $ym) for ($d = 1; $d <= 28; $d++) $a->temperatures->upsert(sprintf('%s-%02d', $ym, $d), 14.0, 10.0, 18.0);
            },
            'Zäsur' => static fn(App $a) => $a->meters->update('gas', (string)$gas($a)['id'], ['baseline_events' => [['date' => '2025-01-01', 'label' => 'Neue Heizung']]]),
            // Tausch nach der letzten Ablesung, dann der erste Stand des neuen Geräts: Der Verbrauch dazwischen kommt aus
            // dem Schlussstand des alten und dem Anfangsstand des neuen Geräts (F2); der Tausch allein: testADeviceSwapAloneIsNoHit
            'Zählertausch' => static function (App $a) use ($gas, $last): void {
                $r = $last($a);
                $id = (string)$gas($a)['id'];
                $a->meters->replaceDevice('gas', $id, ['date' => date('Y-m-d', strtotime((string)$r['date'] . ' +10 days')),
                    'old_final_counter' => (float)$r['counter'] + 40.0, 'new_initial_counter' => 0.0]);
                $a->readings->create('gas', ['meter_id' => $id, 'date' => date('Y-m-d', strtotime((string)$r['date'] . ' +20 days')), 'counter' => 35.0]);
            },
            'Sicherung einspielen' => static function (App $a): void {
                $a->backups->import(json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/demo-data/personas/eigenheim-klassisch.json'), true), false, true);
            },
        ];
    }

    /**
     * Gemerkt, dann geschrieben: Die nächste Anfrage rechnet neu (kein Treffer), ihre Antwort gleicht der ohne Cache und
     * unterscheidet sich von der vorher gemerkten (die Schreibung hat eine Eingabe geändert).
     */
    #[DataProvider('writes')]
    public function testEveryWriteThatChangesAnInputInvalidates(string $path): void
    {
        $write = self::writePaths()[$path];
        $this->load('messy');
        $before = $this->compute($this->app());
        $again = $this->app();
        self::same($before, $this->compute($again), 'vorher: zweite Anfrage');
        self::assertSame(0, $again->results->stats()['misses'], 'vorher: aus dem Cache');

        $write($this->app());

        $after = $this->app();
        $got = $this->compute($after);
        self::assertGreaterThan(0, $after->results->stats()['misses'], 'nach der Schreibung kein alter Treffer');
        self::same($this->compute($this->app(false)), $got, 'wie ohne Cache');
        self::assertFalse($before === $got, 'die Schreibung ändert eine Eingabe');
        $next = $this->app();
        self::same($got, $this->compute($next), 'danach wieder gemerkt');
        self::assertSame(0, $next->results->stats()['misses']);
    }

    /** Der Gerätetausch allein (ohne neuen Stand) ist eine neue Eingabe: kein alter Treffer, Antwort wie ohne Cache. */
    public function testADeviceSwapAloneIsNoHit(): void
    {
        $this->load('messy');
        $this->compute($this->app());
        $w = $this->app();
        $m = $w->meters->list('gas')[0];
        $list = $w->readings->list('gas', (string)$m['id']);
        usort($list, fn($x, $y) => strcmp((string)$x['date'], (string)$y['date']));
        $last = end($list);
        $w->meters->replaceDevice('gas', (string)$m['id'], ['date' => date('Y-m-d', strtotime((string)$last['date'] . ' +10 days')),
            'old_final_counter' => (float)$last['counter'] + 40.0, 'new_initial_counter' => 0.0]);
        $after = $this->app();
        $got = $this->compute($after);
        self::assertSame(0, $after->results->stats()['hits'], 'kein Treffer nach dem Tausch');
        self::same($this->compute($this->app(false)), $got, 'wie ohne Cache');
    }

    /** Rückgängig über den Verlauf: die Ablesung einer Übernahme zurückgenommen (RecordChanges). */
    public function testUndoInvalidates(): void
    {
        $this->load('messy');
        $w = $this->app();
        $meter = $w->meters->list('gas')[0];
        $list = $w->readings->list('gas', (string)$meter['id']);
        usort($list, fn($x, $y) => strcmp((string)$x['date'], (string)$y['date']));
        $last = end($list);
        [$reading, $changes] = $w->activity->capturing(fn(): array => $w->readings->create('gas', ['meter_id' => $meter['id'],
            'date' => date('Y-m-d', strtotime((string)$last['date'] . ' +20 days')), 'counter' => (float)$last['counter'] + 180.0]));
        $entry = $w->activity->record(['action' => 'updated', 'subject' => ['kind' => 'reading', 'uid' => 'reading:gas:' . $reading['id'],
            'occurrence' => 'reading:gas:' . $reading['id'] . '@mcp'], 'by' => ['type' => 'key', 'name' => 'KI', 'via' => 'mcp']]);
        $w->activity->attachRevert([(string)$entry['id']], $changes, []);

        $with = $this->compute($this->app());
        self::same($with, $this->compute($this->app()), 'vorher: zweite Anfrage');
        $this->app()->activity->undo((string)$entry['id']);
        $after = $this->app();
        $got = $this->compute($after);
        self::assertGreaterThan(0, $after->results->stats()['misses']);
        self::same($this->compute($this->app(false)), $got, 'wie ohne Cache');
        self::assertFalse($with === $got, 'die Ablesung ist zurückgenommen');
    }

    /** Der Cache gehört nicht ins Backup (ein Zwischenspeicher, nach dem Einspielen ohnehin ungültig). */
    public function testTheCacheIsNotInTheBackup(): void
    {
        $this->load('messy');
        $app = $this->app();
        $this->compute($app);
        $entries = glob($this->dir . '/cache/r*.json') ?: [];
        self::assertNotSame([], $entries);
        $marker = (string)json_decode((string)file_get_contents($entries[0]), true)['key'];
        $payload = json_encode($this->app()->backups->export(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        self::assertStringNotContainsString(substr($marker, 0, 40), (string)$payload);
        self::assertStringNotContainsString('"cache"', (string)$payload);
    }

    /** Sprache, Stichtag und der Lauf nach Tagen sind Teil des Schlüssels. */
    public function testLanguageDayAndRunArePartOfTheKey(): void
    {
        $this->load('eigenheim-klassisch');
        $de = $this->app();
        $m = $de->meters->list('gas')[0];
        $de->consumption->forMeter('gas', $m, null, self::DAY);
        $en = $this->app(true, 'en');
        $en->consumption->forMeter('gas', $m, null, self::DAY);
        self::assertSame(['hits' => 0, 'misses' => 1], array_intersect_key($en->results->stats(), ['hits' => 1, 'misses' => 1]), 'andere Sprache');
        $day = $this->app();
        $day->consumption->forMeter('gas', $m, null, '2026-06-16');
        self::assertSame(0, $day->results->stats()['hits'], 'anderer Stichtag');
        // nach dem Wetter gemerkt, nach Tagen gefragt: ein eigener Eintrag mit anderen Monatswerten (Paket A1)
        $byWeather = $this->app()->consumption->forMeter('gas', $m, null, self::DAY);
        $days = $this->app();
        $byDays = $days->consumption->withoutDistribution(fn() => $days->consumption->forMeter('gas', $m, null, self::DAY));
        self::assertSame(0, $days->results->stats()['hits'], 'anderer Lauf');
        self::assertFalse($byWeather === $byDays, 'nach Tagen andere Monatswerte');
        $plain = $this->app(false)->consumption;
        self::same($byDays, $plain->withoutDistribution(fn() => $plain->forMeter('gas', $m, null, self::DAY)), 'wie ohne Cache');
    }

    /** Nach dem ersten Schreiben der Anfrage (auch gepuffert im Stapel) und mit übersteuerten Schaltern: nicht über Anfragen. */
    public function testNotAcrossRequestsAfterAWriteOrWithOverrides(): void
    {
        $this->load('messy');
        $a = $this->app();
        $m = $a->meters->list('gas')[0];
        $a->consumption->forMeter('gas', $m);
        $stored = count(glob($this->dir . '/cache/r*.json') ?: []);
        self::assertGreaterThan(0, $stored);

        // im Stapel: Die Rechnung sieht die gepufferte Ablesung, die Platte nicht
        $b = $this->app();
        $rows = $b->store->batch(function () use ($b, $m): array {
            $b->readings->create('gas', ['meter_id' => $m['id'], 'date' => '2026-02-25', 'counter' => 99999.0]);
            return $b->consumption->forMeter('gas', $m);
        });
        self::assertSame(['hits' => 0, 'misses' => 0, 'stored' => 0], array_intersect_key($b->results->stats(), ['hits' => 1, 'misses' => 1, 'stored' => 1]),
            'im Stapel weder gelesen noch gemerkt');
        self::assertNotSame($this->app(false)->consumption->forMeter('gas', $m), [], 'Rechnung läuft');
        unset($rows);

        $c = $this->app();
        $c->consumption->setWeatherDistribution(false);
        $c->consumption->forMeter('gas', $c->meters->list('gas')[0]);
        self::assertSame(0, $c->results->stats()['hits'] + $c->results->stats()['stored'], 'übersteuerte Schalter');
    }

    /**
     * Ein Zyklus (zwei Wasserzähler messen gegenseitig das Schmutzwasser) bricht ab; was dabei rechnete, hängt an der
     * Reihenfolge und wird nicht über Anfragen gemerkt. Ein Treffer gäbe sonst einer anderen Anfrage die Zeilen aus dem
     * Zusammenhang der ersten.
     */
    public function testAComputationThatBrokeACycleIsNotKept(): void
    {
        $app = $this->container();
        $dev = fn(string $id) => [['id' => "d_$id", 'serial' => null, 'installed_on' => '2025-01-01', 'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null]];
        $app->store->write('settings.json', ['active_utilities' => ['wasser']]);
        $app->store->write('wasser/meters.json', [
            ['id' => 'm_wasser_a', 'name' => 'A', 'icon' => '', 'created_at' => '2025-01-01', 'active' => true, 'notes' => '', 'devices' => $dev('a')],
            ['id' => 'm_wasser_b', 'name' => 'B', 'icon' => '', 'created_at' => '2025-01-01', 'active' => true, 'notes' => '', 'devices' => $dev('b')],
        ]);
        $rows = [];
        foreach (['a', 'b'] as $x) foreach (['2025-01-01' => 0.0, '2025-02-01' => 10.0, '2025-03-01' => 21.0] as $d => $v) {
            $rows[] = ['id' => "r_$x$d", 'meter_id' => "m_wasser_$x", 'device_id' => "d_$x", 'date' => $d, 'counter' => $v, 'price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false];
        }
        $app->store->write('wasser/readings.json', $rows);
        $contract = fn(string $x, string $other) => ['id' => "c_$x", 'meter_id' => "m_wasser_$x", 'provider' => 'Stadtwerke Musterstadt', 'tariff_name' => 'Wasser',
            'start' => '2025-01-01', 'end' => null, 'trinkwasser' => ['working_prices' => [['from' => '2025-01-01', 'ct_per_m3' => 200.0]], 'base_prices' => []],
            'schmutzwasser' => ['basis' => 'separater_zaehler', 'separater_zaehler_meter_id' => "m_wasser_$other", 'working_prices' => [['from' => '2025-01-01', 'ct_per_m3' => 250.0]]],
            'advance_payments' => []];
        $app->store->write('wasser/contracts.json', [$contract('a', 'b'), $contract('b', 'a')]);

        $first = $this->app();
        $a = $first->meters->list('wasser')[0];
        $rowsA = $first->consumption->forMeter('wasser', $a, null, '2025-03-31');
        $names = array_map('basename', glob($this->dir . '/cache/r*.json') ?: []);
        self::assertSame(0, $first->results->stats()['stored'], 'A rechnete mit B, B mit dem abgebrochenen A: nichts gemerkt ' . implode(',', $names));
        self::assertNotSame([], $rowsA);
        // B für sich: ohne Zyklus über A gerechnet ist es ein anderes Ergebnis als B im Zusammenhang von A
        $second = $this->app();
        $b = $second->meters->list('wasser')[1];
        self::same($this->app(false)->consumption->forMeter('wasser', $b, null, '2025-03-31'), $second->consumption->forMeter('wasser', $b, null, '2025-03-31'), 'B wie ohne Cache');
    }
}
