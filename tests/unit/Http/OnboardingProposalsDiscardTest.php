<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Services\Mcp\McpContext;
use Energietracker\Services\Mcp\PendingChanges;
use Energietracker\Support\LocalizedException;
use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.14.0 (Onboarding O3, Nachtrag O1) — Offene Vorschläge der KI zeigen nach einem löschenden Weg auf Daten, die es
 * nicht mehr gibt. Sie werden verworfen (Status `discarded`, ohne Nutzdaten; `apply_proposal` sagt warum):
 *  - „Neu anfangen › ganz leer“ und „Beispielhaushalt verlassen“ (beide Wege) und „Beispielhaushalt laden“: alle,
 *  - „Zähler samt Daten löschen“: die, deren Ablesung oder Zuordnung auf den Zähler zeigt.
 * „Zähler und Verträge behalten“ verwirft nichts (die Zähler bleiben). Das Protokoll der KI bleibt.
 */
#[CoversNothing]
final class OnboardingProposalsDiscardTest extends HttpServerTestCase
{
    protected bool $defaultMeters = false;

    private const SUMMARY = 'Strom: Stand 1 234 kWh eintragen.';

    /** @return array{status:int, body:string, data:mixed} */
    private function call(string $method, string $path, mixed $payload = null): array
    {
        $r = $this->request($method, $path, ['Content-Type: application/json', "Origin: {$this->base}", 'X-ET-Language: de'],
            $payload === null ? null : json_encode($payload));
        $j = json_decode($r['body'], true);
        return ['status' => $r['status'], 'body' => $r['body'], 'data' => $j['data'] ?? null];
    }

    private function pending(): PendingChanges
    {
        return new PendingChanges($this->dataDir);
    }

    private function ctx(): McpContext
    {
        return new McpContext('k_test0001', 'Test-Schlüssel', 'mcp_write', 'de');
    }

    /** @param array<string,mixed> $payload */
    private function propose(array $payload): string
    {
        return $this->pending()->create($this->ctx(), 'reading', $payload, self::SUMMARY, PendingChanges::TTL_APP_SECONDS)['id'];
    }

    private function proposalState(string $id): string
    {
        try {
            $this->pending()->status($id, $this->ctx(), self::SUMMARY);
            return 'open';
        } catch (LocalizedException $e) {
            return $e->key;
        }
    }

    /** @return array{strom: string, wasser: string} */
    private function household(): array
    {
        $this->startServer(['language' => 'de']);
        $setup = $this->call('POST', '/api/household/setup', ['utilities' => ['strom', 'wasser']]);
        self::assertSame(200, $setup['status'], $setup['body']);
        $ids = [];
        foreach ($setup['data']['created'] as $m) $ids[$m['utility']] = (string)$m['id'];
        foreach (['strom', 'wasser'] as $u) {
            self::assertSame(201, $this->call('POST', "/api/utility/$u/readings", ['meter_id' => $ids[$u], 'date' => '2026-01-01', 'counter' => 10])['status']);
        }
        return $ids;
    }

    public function testDeletingAMeterWithDataDiscardsOnlyTheProposalsForIt(): void
    {
        $ids = $this->household();
        $mine = $this->propose(['utility' => 'strom', 'meter_id' => $ids['strom'], 'date' => '2026-02-01', 'counter' => 20]);
        $doc = $this->propose(['document_id' => 'in_x', 'assignment' => ['utility' => 'strom', 'meter_id' => $ids['strom']]]);
        $other = $this->propose(['utility' => 'wasser', 'meter_id' => $ids['wasser'], 'date' => '2026-02-01', 'counter' => 20]);
        $sameIdOtherKind = $this->propose(['utility' => 'gas', 'meter_id' => $ids['strom'], 'date' => '2026-02-01', 'counter' => 20]);

        $del = $this->call('DELETE', "/api/utility/strom/meters/{$ids['strom']}?with_data=1");
        self::assertSame(200, $del['status'], $del['body']);

        self::assertSame('errors.mcp.proposal.discarded', $this->proposalState($mine), 'Ablesung am gelöschten Zähler');
        self::assertSame('errors.mcp.proposal.discarded', $this->proposalState($doc), 'Dokument, zugeordnet zum gelöschten Zähler');
        self::assertSame('open', $this->proposalState($other), 'Vorschlag für einen anderen Zähler bleibt');
        self::assertSame('open', $this->proposalState($sameIdOtherKind), 'nur derselbe Zähler derselben Art');
        $open = array_column($this->pending()->listOpen(), 'id');
        sort($open);
        $want = [$other, $sameIdOtherKind];
        sort($want);
        self::assertSame($want, $open, 'in der App nur noch die offenen');
        // ohne Nutzdaten gespeichert
        $raw = json_decode((string)file_get_contents($this->dataDir . '/mcp/pending.json'), true);
        self::assertSame('discarded', $raw[$mine]['status']);
        self::assertArrayNotHasKey('payload', $raw[$mine]);
    }

    public function testADiscardedProposalCannotBeAppliedInTheApp(): void
    {
        $ids = $this->household();
        $id = $this->propose(['utility' => 'strom', 'meter_id' => $ids['strom'], 'date' => '2026-02-01', 'counter' => 20]);
        self::assertSame(200, $this->call('DELETE', "/api/utility/strom/meters/{$ids['strom']}?with_data=1")['status']);
        $this->expectException(LocalizedException::class);
        $this->pending()->consumeInApp($id, fn(array $p): array => ['applied' => [$p]]);
    }

    public function testStartingOverEmptyDiscardsEveryOpenProposalAndKeepStructureNone(): void
    {
        $ids = $this->household();
        $a = $this->propose(['utility' => 'strom', 'meter_id' => $ids['strom'], 'date' => '2026-02-01', 'counter' => 20]);
        $keep = $this->call('POST', '/api/household/reset', ['mode' => 'keep_structure', 'confirm' => 'NEU']);
        self::assertSame(200, $keep['status'], $keep['body']);
        self::assertSame('open', $this->proposalState($a), 'Zähler bleiben: der Vorschlag gilt weiter');

        $b = $this->propose(['utility' => 'wasser', 'meter_id' => $ids['wasser'], 'date' => '2026-02-01', 'counter' => 20]);
        $empty = $this->call('POST', '/api/household/reset', ['mode' => 'empty', 'confirm' => 'NEU']);
        self::assertSame(200, $empty['status'], $empty['body']);
        self::assertSame('errors.mcp.proposal.discarded', $this->proposalState($a));
        self::assertSame('errors.mcp.proposal.discarded', $this->proposalState($b));
        self::assertSame([], $this->pending()->listOpen());
    }

    public function testLoadingAndLeavingTheSampleHouseholdDiscardProposals(): void
    {
        $ids = $this->household();
        $before = $this->propose(['utility' => 'strom', 'meter_id' => $ids['strom'], 'date' => '2026-02-01', 'counter' => 20]);
        $import = $this->call('POST', '/api/demo/import', ['force' => true, 'persona' => 'mieterin']);
        self::assertSame(200, $import['status'], $import['body']);
        self::assertSame('errors.mcp.proposal.discarded', $this->proposalState($before), 'Laden ersetzt den Haushalt');

        $inDemo = $this->propose(['utility' => 'strom', 'meter_id' => 'm_strom_x', 'date' => '2026-02-01', 'counter' => 20]);
        $leave = $this->call('POST', '/api/demo/leave', ['to' => 'before']);
        self::assertSame(200, $leave['status'], $leave['body']);
        self::assertSame('errors.mcp.proposal.discarded', $this->proposalState($inDemo), 'Verlassen zum Stand davor');

        self::assertSame(200, $this->call('POST', '/api/demo/import', ['force' => true, 'persona' => 'mieterin'])['status']);
        $again = $this->propose(['utility' => 'strom', 'meter_id' => 'm_strom_y', 'date' => '2026-02-01', 'counter' => 20]);
        self::assertSame(200, $this->call('POST', '/api/demo/leave', ['to' => 'empty'])['status']);
        self::assertSame('errors.mcp.proposal.discarded', $this->proposalState($again), 'Verlassen ins leere Haus');
    }

    public function testAnAppliedProposalStaysApplied(): void
    {
        $ids = $this->household();
        $id = $this->propose(['utility' => 'strom', 'meter_id' => $ids['strom'], 'date' => '2026-02-01', 'counter' => 20]);
        $this->pending()->consumeInApp($id, fn(array $p): array => ['applied' => [['kind' => 'reading']]]);
        self::assertSame(200, $this->call('POST', '/api/household/reset', ['mode' => 'empty', 'confirm' => 'NEU'])['status']);
        $raw = json_decode((string)file_get_contents($this->dataDir . '/mcp/pending.json'), true);
        self::assertSame('applied', $raw[$id]['status'], 'Übernommenes bleibt, wie es ist (Antwort beim Wiederholen)');
    }
}
