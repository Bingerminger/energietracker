<?php
declare(strict_types=1);

namespace Energietracker\Tests\Fixtures\TestServerAbort;

use Energietracker\Tests\Support\ServerWatch;
use Energietracker\Tests\Support\TestPorts;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 — Vorlage für tests/unit/Support/ServerWatchTest.php, nicht Teil der Runde (liegt außerhalb von tests/unit).
 * Wie ein Test mit eigenem `proc_open` (ohne HttpServerTestCase): startet selbst einen `php -S`, meldet ihn bei der
 * Wache an, nennt Prozessnummer und Ordner in der Datei aus `ET_TEST_SERVER_NOTE` und wartet auf den Abbruch.
 */
#[CoversNothing]
final class WaitsWithOwnServerTest extends TestCase
{
    public function testStartsItsOwnServerAndWaitsForTheAbort(): void
    {
        $dir = sys_get_temp_dir() . '/et-own-server-' . bin2hex(random_bytes(4));
        mkdir($dir, 0700, true);
        file_put_contents("$dir/index.php", "<?php echo 'ok';");
        $port = TestPorts::free();
        $proc = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', $dir],
            [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, $dir);
        ServerWatch::add($proc, $dir);
        for ($i = 0; $i < 100 && @file_get_contents("http://127.0.0.1:$port/") !== 'ok'; $i++) usleep(50_000);
        file_put_contents((string)getenv('ET_TEST_SERVER_NOTE'), proc_get_status($proc)['pid'] . "\n" . $dir);
        for ($i = 0; $i < 600; $i++) usleep(100_000);
        self::fail('niemand hat den Lauf abgebrochen');
    }
}
