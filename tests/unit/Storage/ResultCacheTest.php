<?php
declare(strict_types=1);

namespace Energietracker\Tests\Storage;

use Energietracker\Storage\JsonStore;
use Energietracker\Storage\ResultCache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 (N1006, Paket B1) — Ergebnisse über Anfragen in `data/cache/`: Ein Eintrag gilt nur für dieselben Daten,
 * denselben Code und denselben Tag; er kommt genau so zurück, wie er gerechnet wurde; Fehler bleiben still.
 *
 * Die Uhr ist injiziert (`+ 10 s`: Die Eingaben gelten als alt genug, ResultCache::SETTLE_SECONDS). Wo es auf die
 * echte Uhr ankommt (dieselbe Sekunde, zwei Prozesse), prüft das ResultCacheProcessTest.
 */
#[CoversClass(ResultCache::class)]
final class ResultCacheTest extends TestCase
{
    private string $dir;
    private string $code;
    private JsonStore $store;

    protected function setUp(): void
    {
        $base = sys_get_temp_dir() . '/et-cache-' . bin2hex(random_bytes(5));
        mkdir("$base/data/gas", 0755, true);
        mkdir("$base/code/src/Services", 0755, true);
        mkdir("$base/code/public/locales", 0755, true);
        $this->dir = (realpath($base) ?: $base) . '/data';
        $this->code = (realpath($base) ?: $base) . '/code';
        file_put_contents("$this->code/src/Services/X.php", "<?php // eins\n");
        file_put_contents("$this->code/public/locales/de.json", '{"a":"b"}');
        file_put_contents("$this->code/VERSION", "3.14.0\n");
        $this->store = new JsonStore($this->dir);
        $this->store->write('settings.json', ['language' => 'de']);
        $this->store->write('gas/readings.json', [['id' => 'r1', 'date' => '2026-01-01', 'counter' => 1.5]]);
        $this->envCache = getenv('ET_CACHE');
        putenv('ET_CACHE');
    }

    /** ET_CACHE vor dem Test (wird zurückgesetzt) */
    private string|false $envCache = false;

    protected function tearDown(): void
    {
        putenv($this->envCache === false ? 'ET_CACHE' : 'ET_CACHE=' . $this->envCache);
        @chmod($this->dir, 0755);
        exec('rm -rf ' . escapeshellarg(dirname($this->dir)));
    }

    /** Eine neue Anfrage: neuer Store, neuer Cache, die Uhr zehn Sekunden später (Eingaben alt genug). */
    private function cache(?JsonStore $store = null, float $ahead = 10.0, ?int $maxBytes = null): ResultCache
    {
        return new ResultCache($store ?? new JsonStore($this->dir), $this->code, static fn(): float => microtime(true) + $ahead, $maxBytes);
    }

    /** @return list<string> Einträge im Ordner */
    private function entries(): array
    {
        return array_values(array_filter(@scandir($this->dir . '/cache') ?: [], fn($n) => str_ends_with($n, '.json')));
    }

    public function testTheValuesThatSwitchItOff(): void
    {
        foreach (['off', 'OFF', ' off ', '0', 'false', 'no'] as $v) {
            putenv("ET_CACHE=$v");
            self::assertTrue(ResultCache::off(), "„{$v}“ schaltet ab");
        }
        foreach (['', 'on', '1', 'yes', 'aus'] as $v) {
            putenv("ET_CACHE=$v");
            self::assertFalse(ResultCache::off(), "„{$v}“ schaltet nicht ab");
        }
        putenv('ET_CACHE=off');
        $c = $this->cache();
        $c->save('k', ['rows' => [1]]);
        self::assertNull($c->load('k'));
        self::assertDirectoryDoesNotExist($this->dir . '/cache', 'abgeschaltet: kein Ordner');
    }

    public function testAValueComesBackExactlyAsItWasComputed(): void
    {
        $value = ['rows' => [['ym' => '2026-01', 'kwh' => 10.0, 'raw' => -0.0, 'x' => 0.1 + 0.2, 'n' => 5, 'big' => 1.0e25, 'tiny' => 1.0e-10,
            'text' => 'Gaszähler „Keller“', 'none' => null, 'flag' => false, 'list' => [], 'sparse' => [3 => 1.5, 1 => 2.5]]],
            'grid' => ['2026-01' => ['15' => 310.25, '15.5' => 325.5]]];
        $precision = ini_get('serialize_precision');
        ini_set('serialize_precision', '14');   // eine abweichende php.ini: gerechnet wird mit allen Stellen
        try {
            $this->cache()->save('gas|m1', $value);
        } finally {
            ini_set('serialize_precision', (string)$precision);
        }
        self::assertSame($value, $this->cache()->load('gas|m1'), 'Kommazahl bleibt Kommazahl, alle Stellen, Schlüssel wie gerechnet');
        self::assertCount(1, $this->entries());
        self::assertNull($this->cache()->load('gas|m2'), 'anderer Schlüssel');
    }

    /**
     * Zeilen kompakt (packRows): genau dieselben Zeilen zurück, und gelesen teilen die Zeilen einer Form ihre Schlüssel.
     * JSON gäbe jeder Zeile eigene Texte für die Schlüssel; die Spitze eines Treffers lag so über der Rechnung.
     */
    public function testRowsComeBackExactlyAndShareTheirKeys(): void
    {
        // 1000 Zeilen genügen für das Verhältnis. Mit 3000 hob dieser eine Test die Spitze der ganzen Runde in einem Prozess
        // um 20 MB (v3.14: 182 statt 162 MB; der Speicher wird zwischen den Tests geleert, nicht in einem)
        $rows = [];
        for ($i = 0; $i < 1000; $i++) {
            $r = ['ym' => sprintf('%04d-%02d', 2000 + intdiv($i, 12), $i % 12 + 1), 'kwh' => $i * 1.5, 'raw' => (float)$i, 'days' => 30];
            for ($k = 0; $k < 30; $k++) $r["feld_$k"] = $k % 3 ? null : $k * 0.5;
            if ($i % 7 === 0) $r['distributed_by'] = 'heat';   // eine zweite Form
            $rows[] = $r;
        }
        $rows[] = [];
        $rows[] = [3 => 'a', 1 => 'b'];
        $packed = ResultCache::packRows($rows);
        self::assertCount(4, $packed['forms']);
        $json = json_encode($packed, JSON_PRESERVE_ZERO_FRACTION);
        $plainJson = json_encode($rows, JSON_PRESERVE_ZERO_FRACTION);
        self::assertSame($rows, ResultCache::unpackRows(json_decode($json, true)));
        $m0 = memory_get_usage();
        $plain = json_decode($plainJson, true);
        $plainBytes = memory_get_usage() - $m0;
        $m0 = memory_get_usage();
        $decoded = json_decode($json, true);
        $back = ResultCache::unpackRows($decoded);
        unset($decoded);
        $packedBytes = memory_get_usage() - $m0;
        self::assertSame($plain, $back);
        self::assertLessThan($plainBytes * 0.8, $packedBytes, "gelesen: $packedBytes statt $plainBytes Byte");   // gemessen rund 0,71
        // keine Liste von Datensätzen: unverändert; eine fremde Form: null (dann wird gerechnet)
        self::assertSame(['plain' => ['a' => 1]], ResultCache::packRows(['a' => 1]));
        self::assertSame([1, 2], ResultCache::unpackRows(ResultCache::packRows([1, 2])));
        self::assertNull(ResultCache::unpackRows(['forms' => [['a']], 'rows' => [[0, [1, 2]]]]));
    }

    /**
     * Abstand der Uhr von PHP zur Uhr der Dateien (sonst 0): Unter einer verstellten Uhr (tools/zeitreise.sh, libfaketime
     * ohne stat) lägen alle Dateien weit zurück. Die Probe misst so gegen die Zeit, die die Dateien tragen.
     */
    private function fileClockOffset(): float
    {
        $probe = $this->dir . '/../uhr.probe';
        file_put_contents($probe, 'x');
        clearstatcache();
        $offset = (float)filemtime($probe) - time();
        unlink($probe);
        return $offset;
    }

    public function testNothingIsKeptWhileAnInputIsYoungerThanTheSettleTime(): void
    {
        $c = $this->cache(null, $this->fileClockOffset());   // die Uhr der Dateien: die Daten sind eben geschrieben
        $c->save('k', ['rows' => [1]]);
        self::assertDirectoryDoesNotExist($this->dir . '/cache');
        self::assertFalse($c->stats()['usable']);
        // ebenso, wenn eben der Code geändert wurde
        touch("$this->code/src/Services/X.php", time() + 5);
        $c = $this->cache(null, 1.0);
        $c->save('k', ['rows' => [1]]);
        self::assertDirectoryDoesNotExist($this->dir . '/cache', 'Code jünger als SETTLE_SECONDS');
    }

    public function testEveryWriteOfTheAppInvalidates(): void
    {
        $this->cache()->save('k', ['rows' => [1]]);
        self::assertSame(['rows' => [1]], $this->cache()->load('k'));
        // derselbe Inhalt, neu geschrieben (tmp + rename: neue Inode)
        (new JsonStore($this->dir))->write('gas/readings.json', [['id' => 'r1', 'date' => '2026-01-01', 'counter' => 1.5]]);
        self::assertNull($this->cache()->load('k'));
        // eine neue Datei, eine gelöschte
        $this->cache()->save('k', ['rows' => [2]]);
        (new JsonStore($this->dir))->write('gas/contracts.json', []);
        self::assertNull($this->cache()->load('k'), 'neue Datei');
        $this->cache()->save('k', ['rows' => [3]]);
        unlink($this->dir . '/gas/contracts.json');
        self::assertNull($this->cache()->load('k'), 'gelöschte Datei');
    }

    /** Ein fremder Schreiber in derselben Datei mit derselben Größe und zurückgedrehter mtime: die ctime verrät ihn. */
    public function testAForeignInPlaceWriteWithTheOldTimeIsSeen(): void
    {
        $file = $this->dir . '/gas/readings.json';
        $mtime = filemtime($file);
        $this->cache()->save('k', ['rows' => [1]]);
        sleep(1);   // die ctime springt in die nächste Sekunde
        $old = (string)file_get_contents($file);
        $new = str_replace('1.5', '9.5', $old);
        self::assertSame(strlen($old), strlen($new));
        $fp = fopen($file, 'r+');
        fwrite($fp, $new);
        fclose($fp);
        touch($file, $mtime);
        clearstatcache();
        self::assertSame($mtime, filemtime($file), 'mtime wie vorher');
        self::assertNull($this->cache()->load('k'));
    }

    /** Ändert ein fremder Schreiber eine Eingabe, während gerechnet wird, gilt das Ergebnis nicht. */
    public function testAChangeDuringTheComputationIsNotKept(): void
    {
        $c = $this->cache();   // Signatur vor dem Lesen
        file_put_contents($this->dir . '/gas/meters.json', '[]');   // fremder Schreiber, mitten in der Rechnung
        $c->save('k', ['rows' => [1]]);
        self::assertSame([], $this->entries(), 'Signatur nach dem Rechnen anders: nicht gemerkt');
        self::assertSame(1, $c->stats()['skipped']);
    }

    public function testFoldersThatAreNoInputDoNotInvalidate(): void
    {
        $this->cache()->save('k', ['rows' => [1]]);
        $store = new JsonStore($this->dir);
        $store->write('intervals/strom-2025.json', [1, 2]);
        $store->writeBinary('attachments/att_1.pdf', '%PDF');
        @mkdir($this->dir . '/logs');
        file_put_contents($this->dir . '/logs/app.json', '{}');
        file_put_contents($this->dir . '/settings.json.tmp.abcd', 'x');   // Temp-Datei eines Schreibvorgangs
        self::assertSame(['rows' => [1]], $this->cache()->load('k'));
    }

    public function testTheStandOfTheCodeIsPartOfTheKey(): void
    {
        $this->cache()->save('k', ['rows' => [1]]);
        // in derselben Sekunde und gleich groß sähe die Signatur nichts; das schließt im Betrieb die Wartezeit
        // (SETTLE_SECONDS), die hier mit der vorgestellten Uhr nicht greift: darum eine andere Größe
        file_put_contents("$this->code/src/Services/X.php", "<?php // zweite Fassung\n");   // VERSION bleibt gleich
        self::assertNull($this->cache()->load('k'), 'geänderter Code');
        $this->cache()->save('k', ['rows' => [2]]);
        file_put_contents("$this->code/public/locales/de.json", '{"a":"cc"}');
        self::assertNull($this->cache()->load('k'), 'geänderter Katalog');
        $this->cache()->save('k', ['rows' => [3]]);
        file_put_contents("$this->code/src/Services/Neu.php", "<?php\n");
        self::assertNull($this->cache()->load('k'), 'neue Datei im Code');
    }

    public function testTheStoredKeyIsCompared(): void
    {
        $this->cache()->save('k', ['rows' => [1]]);
        [$name] = $this->entries();
        $path = $this->dir . '/cache/' . $name;
        $e = json_decode((string)file_get_contents($path), true);
        $e['key'] .= 'x';
        file_put_contents($path, json_encode($e));
        self::assertNull($this->cache()->load('k'));
        file_put_contents($path, '{kaputt');
        self::assertNull($this->cache()->load('k'), 'unlesbar: neu rechnen, kein Fehler');
    }

    public function testEntriesOfAnOtherStandAreClearedAndTheFolderStaysSmall(): void
    {
        $this->cache()->save('a', ['rows' => [1]]);
        (new JsonStore($this->dir))->write('settings.json', ['language' => 'en']);
        $this->cache()->save('b', ['rows' => [2]]);
        self::assertCount(1, $this->entries(), 'Eintrag des alten Stands geräumt');
        file_put_contents($this->dir . '/cache/' . \Energietracker\Storage\MemoryPeak::FILE, '{}');
        touch($this->dir . '/cache/' . $this->entryFor('b'), time() - 200);
        $c = $this->cache(null, 10.0, 600);
        foreach (['c', 'd', 'e', 'f'] as $i => $k) {
            $c->save($k, ['rows' => [str_repeat('x', 100)]]);
            touch($this->dir . '/cache/' . $this->entryFor($k), time() - 100 + $i);
        }
        $size = array_sum(array_map(fn($n) => filesize($this->dir . '/cache/' . $n), array_filter($this->entries(), fn($n) => str_starts_with($n, 'r'))));
        self::assertLessThanOrEqual(600, $size);
        self::assertNotNull($this->cache()->load('f'), 'der jüngste bleibt');
        self::assertNull($this->cache()->load('b'), 'die ältesten gehen zuerst');
        self::assertFileExists($this->dir . '/cache/' . \Energietracker\Storage\MemoryPeak::FILE, 'andere Dateien im Ordner bleiben');
    }

    /** Name des Eintrags zu einem Schlüssel (über den Inhalt gesucht). */
    private function entryFor(string $key): string
    {
        foreach ($this->entries() as $n) {
            $e = json_decode((string)file_get_contents($this->dir . '/cache/' . $n), true);
            if (is_array($e) && str_ends_with((string)($e['key'] ?? ''), "\n" . $key)) return $n;
        }
        self::fail("kein Eintrag zu $key");
    }

    public function testWritesWithoutTheStoreAndStaysSilentOnErrors(): void
    {
        $store = new JsonStore($this->dir);
        $store->setWriteGuard(static function (): void { throw new \LogicException('Schreibsperre geholt'); });
        $c = $this->cache($store);
        $c->save('k', ['rows' => [1]]);
        self::assertSame(0, $store->generation(), 'nicht über JsonStore::write');
        self::assertCount(1, $this->entries());
        self::assertSame([], glob($this->dir . '/cache/*.tmp.*') ?: [], 'über tmp + rename, keine Reste');
        // ein Eintrag, den JSON nicht tragen kann: nicht gemerkt, kein Fehler
        $c->save('nan', ['rows' => [NAN]]);
        $c->save('utf8', ['rows' => ["\xB1\x31"]]);
        self::assertNull($this->cache()->load('nan'));
        self::assertNull($this->cache()->load('utf8'));
        // Ordner nicht beschreibbar: still
        exec('rm -rf ' . escapeshellarg($this->dir . '/cache'));
        file_put_contents($this->dir . '/cache', 'eine Datei statt des Ordners');
        $this->cache()->save('k2', ['rows' => [1]]);
        self::assertNull($this->cache()->load('k2'));
        unlink($this->dir . '/cache');
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) return;   // root schreibt trotz Rechten
        chmod($this->dir, 0555);
        $this->cache()->save('k3', ['rows' => [1]]);
        chmod($this->dir, 0755);
        self::assertNull($this->cache()->load('k3'));
    }
}
