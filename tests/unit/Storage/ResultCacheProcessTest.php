<?php
declare(strict_types=1);

namespace Energietracker\Tests\Storage;

use Energietracker\Storage\ResultCache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 (N1006, Paket B1, Risiko 2 der Vorklärung) — Zwei Prozesse und ein fremder Schreiber, mit der echten Uhr.
 *
 * Jede Anfrage ist ein eigener PHP-Prozess (tests/fixtures/result-cache-runner.php: App wie im Betrieb). Der fremde
 * Schreiber ändert `gas/readings.json` an Ort und Stelle (dieselbe Inode), mit derselben Größe, und dreht die mtime
 * zurück, wie es eine Kopie mit `cp -p` oder ein Abgleich auf dem NAS tun kann. `stat` nennt in PHP ganze Sekunden:
 *
 * 1. **In derselben Sekunde** sähe die Signatur nichts. Darum merkt der erste Prozess nichts, solange eine Eingabe
 *    jünger als ResultCache::SETTLE_SECONDS ist; der zweite rechnet neu.
 * 2. **Später** (auch nach der Wartezeit) verrät ihn die ctime (sie setzt das System, kein Programm dreht sie zurück).
 *
 * Erwartet ist jedes Mal die Antwort einer Rechnung ohne Cache auf den neuen Daten.
 */
#[CoversClass(ResultCache::class)]
final class ResultCacheProcessTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $tmp = sys_get_temp_dir() . '/et-b1-proc-' . bin2hex(random_bytes(5));
        mkdir("$tmp/gas", 0755, true);
        $this->dir = realpath($tmp) ?: $tmp;
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    /** Der Haushalt: ein Gaszähler, monatliche Stände; der letzte Stand ist die Stelle des fremden Schreibers. */
    private function writeData(string $last): void
    {
        // ein eingerichteter Datenordner: Der Start der App schreibt dann nichts (sonst merkte sie ohnehin nichts)
        (new \Energietracker\Storage\Migrator(new \Energietracker\Storage\JsonStore($this->dir)))->initFresh();
        file_put_contents("$this->dir/settings.json", json_encode(['language' => 'de', 'active_utilities' => ['gas']]));
        file_put_contents("$this->dir/gas/meters.json", json_encode([['id' => 'm_gas', 'name' => 'Gas', 'icon' => '', 'created_at' => '2025-01-01',
            'active' => true, 'notes' => '', 'devices' => [['id' => 'd1', 'serial' => null, 'installed_on' => '2025-01-01', 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null]]]]));
        $rows = [];
        foreach (['2025-01-01' => '1000.0', '2025-02-01' => '1310.0', '2025-03-01' => '1590.0', '2025-04-01' => '1800.0', '2025-05-01' => $last] as $d => $c) {
            $rows[] = sprintf('{"id":"r_%s","meter_id":"m_gas","device_id":"d1","date":"%s","counter":%s,"price_cents":null,"note":"","is_estimated":false,"is_future":false}', $d, $d, $c);
        }
        file_put_contents("$this->dir/gas/readings.json", '[' . implode(',', $rows) . ']');
    }

    /** Der fremde Schreiber: an Ort und Stelle, dieselbe Größe, die alte mtime. */
    private function foreignWrite(string $from, string $to): void
    {
        $file = "$this->dir/gas/readings.json";
        clearstatcache();
        $mtime = filemtime($file);
        $ino = fileinode($file);
        $old = (string)file_get_contents($file);
        $new = str_replace($from, $to, $old);
        self::assertSame(strlen($old), strlen($new));
        self::assertNotSame($old, $new);
        $fp = fopen($file, 'r+');
        fwrite($fp, $new);
        fclose($fp);
        touch($file, $mtime);
        clearstatcache();
        self::assertSame([$mtime, $ino, strlen($old)], [filemtime($file), fileinode($file), filesize($file)], 'mtime, Inode und Größe wie vorher');
    }

    /** @return array{kwh:float,rows:string,stats:?array} eine Anfrage in einem eigenen Prozess */
    private function request(bool $cache = true): array
    {
        $env = getenv();
        $env['ET_LOG_DEST'] = 'null';
        $env['ET_WEATHER'] = 'off';
        if ($cache) unset($env['ET_CACHE']); else $env['ET_CACHE'] = 'off';
        $p = proc_open([PHP_BINARY, dirname(__DIR__, 2) . '/fixtures/result-cache-runner.php', $this->dir, 'gas', 'm_gas'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 3), $env);
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        proc_close($p);
        $r = json_decode(trim((string)$out), true);
        self::assertIsArray($r, "Antwort des Prozesses: $out $err");
        return $r;
    }

    public function testAForeignWriterInTheSameSecondIsNeverServedStale(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            // am Anfang einer Sekunde beginnen: Daten, erster Prozess und fremder Schreiber in derselben Sekunde
            while (fmod(microtime(true), 1.0) > 0.05) usleep(5000);
            $second = time();
            $this->writeData('2040.0');
            $first = $this->request();
            $this->foreignWrite('2040.0', '2090.0');
            if (time() !== $second) {   // über die Sekundengrenze gerutscht: von vorn
                exec('rm -rf ' . escapeshellarg($this->dir));
                mkdir("$this->dir/gas", 0755, true);
                continue;
            }
            self::assertSame([0, false], [$first['stats']['stored'] ?? null, $first['stats']['usable'] ?? null],
                'eben geschrieben: nichts gemerkt, wegen der Wartezeit');
            $after = $this->request();
            $fresh = $this->request(false);
            self::assertSame($fresh['rows'], $after['rows'], 'die neuen Daten, nicht der Stand des ersten Prozesses');
            self::assertNotSame($first['rows'], $after['rows']);
            return;
        }
        self::fail('in fünf Versuchen nie innerhalb einer Sekunde (Rechner zu langsam?)');
    }

    public function testAForeignWriterAfterTheEntryWasKeptIsSeen(): void
    {
        $this->writeData('2040.0');
        usleep((int)((ResultCache::SETTLE_SECONDS + 1.1) * 1_000_000));   // die Daten sind alt genug
        $first = $this->request();
        self::assertGreaterThan(0, $first['stats']['stored'] ?? 0, 'gemerkt');
        $again = $this->request();
        self::assertSame([1, 0], [$again['stats']['hits'], $again['stats']['misses']], 'zweiter Prozess: Treffer');
        self::assertSame($first['rows'], $again['rows']);

        $this->foreignWrite('2040.0', '2090.0');
        // auch nach der Wartezeit: Dann liest der Cache wieder, und nur die ctime unterscheidet die Signatur
        usleep((int)((ResultCache::SETTLE_SECONDS + 1.1) * 1_000_000));
        $after = $this->request();
        self::assertTrue($after['stats']['usable'] ?? false, 'der Cache gilt wieder (Eingaben alt genug)');
        self::assertSame(0, $after['stats']['hits'], 'kein alter Treffer');
        self::assertSame($this->request(false)['rows'], $after['rows'], 'wie ohne Cache auf den neuen Daten');
        self::assertNotSame($first['rows'], $after['rows']);
    }
}
