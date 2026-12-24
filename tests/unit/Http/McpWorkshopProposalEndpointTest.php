<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.15.0 (W5, E61) — Vorschlag der KI für die Werkstatt über HTTP mit der Verdrahtung aus src/bootstrap.php: Ohne
 * Schlüssel entsteht nichts (401), mit einem Leseschlüssel auch nicht (Werkzeug für `mcp_write`); mit Schreibschlüssel steht
 * der Vorschlag in `GET /api/mcp/proposals` mit Auswahl und Beträgen. `apply_proposal` übernimmt ihn auch mit
 * ausgeschaltetem „nur in der App“ nicht; die App übernimmt ihn (`POST /api/mcp/proposals/{id}/apply`), danach steht ein
 * Eintrag im Verlauf, sonst ändert sich nichts. „Verwerfen“ in der App lehnt ab.
 */
#[CoversNothing]
final class McpWorkshopProposalEndpointTest extends HttpServerTestCase
{
    private const ARGS = ['reason' => 'Die Wärmepumpe passt ins Budget.', 'saving' => ['room_delta' => -1], 'choice' => ['heating' => 'heat_pump'],
        'money' => ['mode' => 'loan', 'loan_years' => 10]];

    /** @return array{status:int, result:array<string,mixed>} */
    private function tool(?string $key, string $name, array $args): array
    {
        $msg = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => (object)$args]];
        $h = ['Content-Type: application/json', 'Accept: application/json, text/event-stream'];
        if ($key !== null) $h[] = "Authorization: Bearer $key";
        $r = $this->request('POST', '/api/mcp', $h, (string)json_encode($msg));
        return ['status' => $r['status'], 'result' => (array)(json_decode($r['body'], true)['result'] ?? [])];
    }

    /** @return array{status:int, code:?string, data:mixed} aus der eigenen Oberfläche */
    private function app(string $method, string $path, mixed $payload = null): array
    {
        $r = $this->request($method, $path, ['Content-Type: application/json', "Origin: {$this->base}", 'X-ET-Language: de'],
            $payload === null ? null : (string)json_encode($payload));
        $j = json_decode($r['body'], true);
        return ['status' => $r['status'], 'code' => $j['code'] ?? null, 'data' => $j['data'] ?? null];
    }

    private function house(): void
    {
        $this->startServer(['language' => 'de', 'mcp_enabled' => true, 'mcp_apply_in_app' => false]);
        $r = $this->app('POST', '/api/demo/import', ['force' => true, 'persona' => 'eigenheim-klassisch']);
        self::assertSame(200, $r['status'], (string)$r['code']);
        // die Einstellungen kommen mit dem Beispielhaushalt: die Schnittstelle danach wieder an, „nur in der App“ aus
        $s = $this->app('PATCH', '/api/settings', ['mcp_enabled' => true, 'mcp_apply_in_app' => false]);
        self::assertSame(200, $s['status'], (string)$s['code']);
    }

    public function testWithoutAKeyNothingAndTheAppAppliesOnlyWithAHistoryEntry(): void
    {
        $this->house();
        // ohne Schlüssel und mit Leseschlüssel: kein Vorschlag
        self::assertSame(401, $this->tool(null, 'propose_workshop_scenario', self::ARGS)['status']);
        $read = (string)$this->json('POST', '/api/auth/keys', ['name' => 'KI lesen', 'scope' => 'mcp'])['key'];
        self::assertSame(403, $this->tool($read, 'propose_workshop_scenario', self::ARGS)['status']);
        self::assertSame([], $this->app('GET', '/api/mcp/proposals')['data']);

        $key = (string)$this->json('POST', '/api/auth/keys', ['name' => 'KI Laptop', 'scope' => 'mcp_write'])['key'];
        $p = $this->tool($key, 'propose_workshop_scenario', self::ARGS)['result']['structuredContent'] ?? [];
        self::assertMatchesRegularExpression('/^mp_[0-9a-f]{24}$/', (string)($p['proposal_id'] ?? ''), json_encode($p) ?: '');
        $open = $this->app('GET', '/api/mcp/proposals')['data'];
        self::assertCount(1, $open);
        self::assertSame(['workshop', 'heat_pump', 1, 10], [$open[0]['kind'], $open[0]['workshop']['selection']['choice']['heating'],
            $open[0]['workshop']['selection']['saving']['room'], $open[0]['workshop']['selection']['money']['loan_years']]);
        self::assertSame(self::ARGS['reason'], $open[0]['untrusted']['reason']);

        // die KI übernimmt nie selbst, auch mit ausgeschaltetem „nur in der App“
        $before = (array)$this->json('GET', '/api/activity');
        $a = $this->tool($key, 'apply_proposal', ['proposal_id' => $p['proposal_id'], 'summary' => $p['summary']])['result']['structuredContent'] ?? [];
        self::assertSame(['awaiting_confirmation', 'app'], [$a['status'] ?? null, $a['confirm_in'] ?? null]);
        self::assertCount(count($before), (array)$this->json('GET', '/api/activity'), 'nichts im Verlauf');

        // in der App: übernommen, ein Eintrag im Verlauf, ohne „Rückgängig“
        $r = $this->app('POST', "/api/mcp/proposals/{$p['proposal_id']}/apply");
        self::assertSame(200, $r['status'], (string)$r['code']);
        self::assertSame('workshop', $r['data']['kind']);
        $act = (array)$this->json('GET', '/api/activity');
        self::assertCount(count($before) + 1, $act);
        $entry = array_values(array_filter($act, fn($e) => ($e['subject']['kind'] ?? '') === 'workshop'))[0] ?? [];
        self::assertSame(['updated', 'KI Laptop', $p['summary']], [$entry['action'] ?? null, $entry['by']['name'] ?? null, $entry['changes'] ?? null]);
        self::assertArrayNotHasKey('revert', $entry);
        self::assertSame([], $this->app('GET', '/api/mcp/proposals')['data']);
        $again = $this->tool($key, 'apply_proposal', ['proposal_id' => $p['proposal_id'], 'summary' => $p['summary']])['result']['structuredContent'] ?? [];
        self::assertSame(['applied', true], [$again['status'] ?? null, $again['repeated'] ?? null]);
    }

    public function testDiscardingInTheAppRejects(): void
    {
        $this->house();
        $key = (string)$this->json('POST', '/api/auth/keys', ['name' => 'KI Laptop', 'scope' => 'mcp_write'])['key'];
        $p = $this->tool($key, 'propose_workshop_scenario', self::ARGS)['result']['structuredContent'] ?? [];
        self::assertSame(200, $this->app('DELETE', "/api/mcp/proposals/{$p['proposal_id']}")['status']);
        self::assertSame([], $this->app('GET', '/api/mcp/proposals')['data']);
        $a = $this->tool($key, 'apply_proposal', ['proposal_id' => $p['proposal_id'], 'summary' => $p['summary']])['result'];
        self::assertSame([true, 'errors.mcp.proposal.rejected'], [$a['isError'] ?? false, $a['structuredContent']['error']['code'] ?? null]);
    }
}
