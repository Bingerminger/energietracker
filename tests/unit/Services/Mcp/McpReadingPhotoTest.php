<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services\Mcp;

/**
 * v3.15.0 (#93, E11 „lesen oder vorschlagen über MCP?“) — Foto nachträglich: Die KI-Schnittstelle bleibt lesend und
 * unverändert. Ein Foto ist ein Beleg für Menschen; `list_readings` antwortet mit und ohne Foto gleich, und kein
 * Werkzeug hängt ein Foto an einen Stand (das geht nur in der App, `PATCH …/readings/{id}` mit `attachment_id`).
 */
final class McpReadingPhotoTest extends McpReadTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->household();
    }

    public function testListReadingsIsTheSameWithAndWithoutAPhoto(): void
    {
        $args = ['utility' => 'gas', 'meter' => 'm_gas_default'];
        $before = $this->callTool('list_readings', $args, $this->context('mcp', self::TODAY));
        $all = $this->store->read('gas/readings.json', []);
        self::assertNotEmpty($all);
        foreach ($all as &$r) $r['attachment_id'] = 'att_0123456789abcdef';
        unset($r);
        $this->store->write('gas/readings.json', $all);
        $after = $this->callTool('list_readings', $args, $this->context('mcp', self::TODAY));
        self::assertSame($before, $after);
        self::assertStringNotContainsString('att_', json_encode($after, JSON_THROW_ON_ERROR));
    }

    public function testNoToolLinksAPhotoToAReading(): void
    {
        $dir = dirname(__DIR__, 4) . '/src/Services/Mcp';
        $n = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $f) {
            if (!str_ends_with((string)$f, '.php')) continue;
            self::assertStringNotContainsString('reading_photo', (string)file_get_contents((string)$f), (string)$f);
            $n++;
        }
        self::assertGreaterThan(10, $n, 'die Werkzeuge der KI liegen unter src/Services/Mcp');
        // der Schreibweg der KI für Stände trägt kein Foto
        self::assertStringNotContainsString('attachment_id', (string)file_get_contents($dir . '/Tools/WriteTools.php'));
    }
}
