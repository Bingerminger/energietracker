<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Services\AgendaService;
use Energietracker\Services\ActivityService;
use Energietracker\Services\ReportModelService;
use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.15.1 (#142) — ein beschädigter Beleg über die Schnittstelle: „Sicherung speichern“ nennt ihn in der Antwort, der
 * Gesundheitscheck und „Zu tun“ nennen ihn, bis er gelöscht oder geheilt ist, und „Zum Stand davor“ nach einem
 * Beispielhaushalt gelingt trotzdem (bis v3.15.0 antwortete es mit 400, und das Beispiel blieb stehen).
 */
#[CoversNothing]
final class DamagedAttachmentEndpointTest extends HttpServerTestCase
{
    protected bool $defaultMeters = false;

    private const KIND = 'attachment_damaged';

    /** @return array{status:int, body:string, data:mixed, code:?string} */
    private function call(string $method, string $path, mixed $payload = null): array
    {
        $r = $this->request($method, $path, ['Content-Type: application/json', "Origin: {$this->base}", 'X-ET-Language: de'],
            $payload === null ? null : json_encode($payload));
        $j = json_decode($r['body'], true);
        return ['status' => $r['status'], 'body' => $r['body'], 'data' => $j['data'] ?? null, 'code' => $j['code'] ?? null];
    }

    /** @return array{0:string, 1:string} Zähler, Beleg */
    private function ownHouseWithADamagedReceipt(): array
    {
        $this->startServer(['language' => 'de']);
        $setup = $this->call('POST', '/api/household/setup', ['utilities' => ['strom']]);
        self::assertSame(200, $setup['status'], $setup['body']);
        $id = (string)$setup['data']['created'][0]['id'];
        self::assertSame(201, $this->call('POST', '/api/utility/strom/readings', ['meter_id' => $id, 'date' => '2025-01-01', 'counter' => 1000])['status']);
        $up = $this->request('POST', '/api/attachments?kind=other&name=Vertrag%20Haus.pdf', ['Content-Type: application/pdf', "Origin: {$this->base}"],
            "%PDF-1.4\n" . str_repeat('x', 600) . "\n%%EOF\n");
        self::assertSame(201, $up['status'], $up['body']);
        $att = (string)json_decode($up['body'], true)['data']['id'];
        file_put_contents($this->dataDir . "/attachments/$att.pdf", "%PDF-1.4\nabgebrochen");
        return [$id, $att];
    }

    /** @return list<array<string,mixed>> */
    private function hints(): array
    {
        $r = $this->call('GET', '/api/agenda?days=90');
        self::assertSame(200, $r['status'], $r['body']);
        return array_values(array_filter($r['data']['events'] ?? [], fn($e) => ($e['kind'] ?? '') === self::KIND));
    }

    public function testTheSnapshotAnswerHealthAndTheToDoListNameTheReceipt(): void
    {
        [, $att] = $this->ownHouseWithADamagedReceipt();
        $snap = $this->call('POST', '/api/backup/snapshot');
        self::assertSame(200, $snap['status'], $snap['body']);
        self::assertSame([['id' => $att, 'name' => 'Vertrag Haus.pdf']], $snap['data']['attachments_damaged'] ?? null);

        $health = $this->request('GET', '/api/health');
        self::assertSame(200, $health['status'], 'nie 503: Dem Container fehlt nichts');
        $h = json_decode($health['body'], true)['data'];
        self::assertSame(['degraded', [$att]], [$h['status'], $h['checks']['attachments']['damaged'] ?? null]);

        $hints = $this->hints();
        self::assertCount(1, $hints);
        self::assertSame(['Der Beleg „Vertrag Haus.pdf“ ist beschädigt und fehlt in neuen Sicherungen. Bitte neu hochladen oder löschen.',
            '#/documents?q=Vertrag%20Haus.pdf', true, false, ['attachment_id' => $att]],
            [$hints[0]['title'], $hints[0]['href'], $hints[0]['due_now'], $hints[0]['can_mark_done'], $hints[0]['ref']]);
        self::assertContains(self::KIND, array_column((array)($this->json('GET', '/api/todo')['items'] ?? []), 'kind'), 'auch in Home Assistant unter „Zu tun“');
        self::assertContains(self::KIND, AgendaService::UNDATED_KINDS, 'kein Termin im Kalender');
        self::assertContains(self::KIND, ReportModelService::AGENDA_NOT_DATES, 'kein Termin im Jahresbericht');
        self::assertNotContains(self::KIND, ActivityService::MANUAL_KINDS, 'erledigt aus den Daten, nicht abhakbar');

        self::assertSame(200, $this->call('DELETE', "/api/attachments/$att?confirm=1")['status']);
        self::assertSame([], $this->hints(), 'gelöscht: nichts mehr zu tun');
        self::assertArrayNotHasKey('attachments_damaged', (array)$this->call('POST', '/api/backup/snapshot')['data'], 'ohne Schaden die Antwort wie bisher');
    }

    public function testBackToTheStateBeforeTheSampleWorksWithADamagedReceipt(): void
    {
        [$meter, $att] = $this->ownHouseWithADamagedReceipt();
        $load = $this->call('POST', '/api/demo/import', ['force' => true, 'persona' => 'mieterin']);
        self::assertSame(200, $load['status'], substr($load['body'], 0, 300));
        self::assertSame([$att], array_column($load['data']['attachments_damaged'] ?? [], 'id'), 'gesagt, bevor das Beispiel das Haus ersetzt');
        $leave = $this->call('POST', '/api/demo/leave', ['to' => 'before']);
        self::assertSame(200, $leave['status'], $leave['body']);
        self::assertSame([$meter], array_column((array)$this->json('GET', '/api/utility/strom/meters'), 'id'), 'das eigene Haus ist wieder da');
    }
}
