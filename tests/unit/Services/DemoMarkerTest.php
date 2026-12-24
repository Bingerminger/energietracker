<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BackupService;
use Energietracker\Services\DemoService;
use Energietracker\Services\Mcp\ToolRegistry;
use Energietracker\Tests\Services\Mcp\McpReadTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 (Onboarding O1, Baustein 5) — die Markierung des Beispielhaushalts:
 *  - Die Aufbewahrung räumt den Rückweg nicht weg, solange der Beispielhaushalt geladen ist (sonst ginge „verlassen →
 *    Stand davor“ nach 30 Tagen verloren); ohne Markierung altert er wie jeder automatische Snapshot.
 *  - Die KI liest sie zuerst: `get_overview` trägt `demo_household`, nur wenn geladen, und passt zu seinem Schema.
 *  - Eine kaputte Markierung gilt als keine.
 */
#[CoversClass(DemoService::class)]
final class DemoMarkerTest extends McpReadTestCase
{
    /** Fünf alte Snapshots vor Beispielhaushalten (40 bis 44 Tage), der älteste ist der markierte. @return list<string> */
    private function oldDemoSnapshots(): array
    {
        $dir = $this->store->path('backups');
        @mkdir($dir, 0755, true);
        $names = [];
        for ($i = 0; $i < 5; $i++) {
            $name = sprintf('pre-demo-2026-01-%02d_101010.json', 10 + $i);
            file_put_contents("$dir/$name", '{}');
            touch("$dir/$name", time() - (44 - $i) * 86400);
            $names[] = $name;
        }
        return $names;
    }

    public function testTheMarkedWayBackOutlivesTheRetention(): void
    {
        $names = $this->oldDemoSnapshots();
        $this->store->write('settings.json', [DemoService::MARKER => ['persona' => 'mieterin', 'loaded_at' => '2026-01-10T10:10:10+01:00', 'snapshot' => $names[0]]]);
        $backups = new BackupService($this->store, $this->i18n);
        $backups->saveSnapshot('pre-demo-');   // ein neuer Snapshot stößt die Aufbewahrung an
        $kept = array_column(array_filter($backups->listSnapshots(), fn($s) => $s['reason'] === 'demo'), 'name');
        self::assertContains($names[0], $kept, 'der markierte Rückweg bleibt, obwohl er der älteste ist');
        self::assertNotContains($names[1], $kept, 'ein anderer alter geht wie bisher');
        self::assertTrue($backups->hasSnapshot($names[0]));
    }

    public function testWithoutMarkerTheSameSnapshotAgesAsBefore(): void
    {
        $names = $this->oldDemoSnapshots();
        $backups = new BackupService($this->store, $this->i18n);
        $backups->saveSnapshot('pre-demo-');
        $kept = array_column(array_filter($backups->listSnapshots(), fn($s) => $s['reason'] === 'demo'), 'name');
        self::assertNotContains($names[0], $kept, 'ohne Markierung gilt die Aufbewahrung (30 Tage, mindestens drei)');
        self::assertCount(3, $kept);
        self::assertFalse($backups->hasSnapshot($names[0]));
        self::assertFalse($backups->hasSnapshot('../settings.json'), 'nur gültige Namen');
    }

    public function testABrokenMarkerIsNoMarker(): void
    {
        foreach ([null, 'mieterin', [], ['persona' => 'nachbar'], ['persona' => ['mieterin']]] as $bad) {
            self::assertNull(DemoService::markerOf($bad), json_encode($bad));
        }
        // v3.14.0 — `before` (Stand vor dem Beispiel) fehlt in einer Markierung von vorher: null
        // v3.15.0 (#112) — dazu `climate_normal` (ob vorher ein Klimanormal da war): fehlt es, null
        self::assertSame(['persona' => 'showcase', 'loaded_at' => '', 'snapshot' => null, 'before' => null, 'climate_normal' => null],
            DemoService::markerOf(['persona' => 'showcase', 'snapshot' => '../../etc/passwd']), 'ein Name, der keiner ist, gilt als fehlend');
        self::assertSame([true, false, null], array_map(fn($v) => DemoService::markerOf(['persona' => 'mieterin', 'climate_normal' => $v])['climate_normal'],
            [true, false, 'ja']), '`climate_normal` nur als Wahrheitswert');
        // v3.14.0 — `before` geprüft: ein bekannter Zustand und ein Wahrheitswert, jeder Teil ohne gültigen Wert null
        self::assertSame(['state' => 'ready', 'data' => true], DemoService::markerOf(['persona' => 'mieterin', 'before' => ['state' => 'ready', 'data' => true]])['before']);
        self::assertSame(['state' => null, 'data' => null], DemoService::markerOf(['persona' => 'mieterin', 'before' => ['state' => 'irgendwas', 'data' => 'ja']])['before']);
        self::assertNull(DemoService::markerOf(['persona' => 'mieterin', 'before' => 'new'])['before']);
        // eigenes Haus unter dem Beispiel: unbekannt gilt als ja, ein Beispiel als Rückweg und ein leeres Haus als nein
        self::assertTrue(DemoService::ownHouseBefore(['before' => null]));
        self::assertTrue(DemoService::ownHouseBefore(['before' => ['state' => 'setup', 'data' => true]]));
        self::assertFalse(DemoService::ownHouseBefore(['before' => ['state' => 'new', 'data' => false]]));
        self::assertFalse(DemoService::ownHouseBefore(['before' => ['state' => 'demo', 'data' => true]]));
    }

    public function testTheAiReadsTheMarkFirstAndOnlyWhenLoaded(): void
    {
        $this->household();
        $ctx = $this->context('mcp', self::TODAY);
        $schema = (new ToolRegistry($this->mcpServices()))->get('get_overview')?->outputSchema;
        $own = $this->rpc('tools/call', ['name' => 'get_overview', 'arguments' => (object)[]], $ctx)['body']['result']['structuredContent'] ?? [];
        self::assertArrayNotHasKey('demo_household', $own, 'ein eigener Haushalt trägt keine Markierung');

        $this->persona('mieterin');
        // wie DemoService::import nach dem Einspielen: die Markierung in den Einstellungen
        $s = (array)$this->store->read('settings.json', []);
        $s[DemoService::MARKER] = ['persona' => 'mieterin', 'loaded_at' => '2026-06-15T09:00:00+02:00', 'snapshot' => 'pre-demo-2026-06-15_090000.json'];
        $this->store->write('settings.json', $s);
        $r =$this->rpc('tools/call', ['name' => 'get_overview', 'arguments' => (object)[]], $this->context('mcp', self::DEMO_TODAY))['body']['result'];
        self::assertFalse($r['isError'] ?? true, (string)($r['content'][0]['text'] ?? ''));
        $demo = $r['structuredContent']['demo_household'] ?? null;
        self::assertSame('mieterin', $demo['persona'] ?? null);
        self::assertArrayNotHasKey('snapshot', $demo, 'der Name des Snapshots geht die KI nichts an');
        self::assertSame('demo_household', array_key_first($r['structuredContent']), 'das Erste, was die KI liest');
        self::assertSame([], \Energietracker\Services\Mcp\Schema::validateJson((string)$r['content'][0]['text'], $schema));
        self::assertSame($this->i18n->t('mcp.demoHousehold', [], 'de'), $demo['note'] ?? null, 'das Feld sagt selbst, was es heißt');
        self::assertStringContainsString('Beispielhaushalt', (string)$demo['note']);
        $en = $this->rpc('tools/call', ['name' => 'get_overview', 'arguments' => (object)[]], $this->context('mcp', self::DEMO_TODAY, 'en'))['body']['result'];
        self::assertStringContainsString('sample household', (string)($en['structuredContent']['demo_household']['note'] ?? ''), 'in der Sprache der KI');
    }
}
