<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services\Mcp;

/**
 * v3.15.0 (#113, E11 „lesen oder vorschlagen über MCP?“) — Ein bearbeiteter Stand aus Home Assistant ist ein eigener
 * Stand. Die KI-Schnittstelle bleibt lesend und unverändert: `list_readings` antwortet vorher und nachher gleich (die
 * Herkunft bleibt wahr, `ingest`; die Oberfläche zeigt kein eigenes Zeichen dafür), und `get_deadlines` folgt derselben
 * Regel wie „Zu tun“ in der App: Nach „Stand ist richtig“ am letzten stehenden Stand gibt es keinen Hinweis
 * `reading_catchup` mehr.
 */
final class McpEditedReadingTest extends McpReadTestCase
{
    private string $strom;

    protected function setUp(): void
    {
        parent::setUp();
        $this->household();
        $this->strom = $this->setMeterDevices('strom', [['id' => 'd_s1', 'serial' => null, 'installed_on' => '2026-01-01', 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
        // aus Home Assistant: steht vom 02.07. bis 08.07., zählt am 09.07. wieder
        $rows = [];
        foreach (['01' => 1000.0, '02' => 1008.0, '03' => 1008.0, '04' => 1008.0, '05' => 1008.0, '06' => 1008.0, '07' => 1008.0, '08' => 1008.0,
                  '09' => 1040.0, '10' => 1045.0] as $d => $c) {
            $rows[] = ['date' => "2026-07-$d", 'counter' => $c, 'device_id' => 'd_s1', 'source' => 'ingest', 'note' => 'Home Assistant'];
        }
        $this->setReadings('strom', $this->strom, $rows);
    }

    /** @return list<string> Arten der Hinweise für Strom */
    private function kinds(): array
    {
        $out = $this->callTool('get_deadlines', ['days' => 30, 'utility' => 'strom'], $this->context('mcp', self::TODAY));
        return array_column($out['events'] ?? [], 'kind');
    }

    public function testListReadingsStaysAndTheDeadlinesFollowTheRule(): void
    {
        $args = ['utility' => 'strom', 'meter' => $this->strom];
        $before = $this->callTool('list_readings', $args, $this->context('mcp', self::TODAY));
        self::assertContains('reading_catchup', $this->kinds(), 'Ausgangslage: eine Lücke mit Hinweis');
        $last = array_values(array_filter($this->readings->list('strom', $this->strom), fn($r) => $r['date'] === '2026-07-08'))[0];
        $this->readings->update('strom', (string)$last['id'], ['is_verified' => true]);
        $first = array_values(array_filter($this->readings->list('strom', $this->strom), fn($r) => $r['date'] === '2026-07-03'))[0];
        $this->readings->update('strom', (string)$first['id'], ['note' => 'Sensor geprüft']);
        self::assertTrue($this->readings->list('strom', $this->strom)[2]['edited'] ?? null, 'der Merker steht in den Daten');
        $after = $this->callTool('list_readings', $args, $this->context('mcp', self::TODAY));
        self::assertNotContains('reading_catchup', $this->kinds(), 'bestätigter Stillstand: kein Hinweis');
        // gleich bis auf die Notiz, die die Person geschrieben hat (die KI liest sie wie jede Notiz)
        $strip = fn(array $o): array => array_map(fn(array $r): array => array_diff_key($r, ['untrusted' => 1]), $o['readings']);
        self::assertSame($strip($before), $strip($after));
        self::assertSame(['ingest'], array_values(array_unique(array_column($after['readings'], 'source'))), 'die Herkunft bleibt wahr');
        self::assertStringNotContainsString('edited', json_encode($after, JSON_THROW_ON_ERROR));
    }
}
