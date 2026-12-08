<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services\Mcp;

use Energietracker\Services\Inbox\Gist;
use Energietracker\Tests\Support\InboxFixture;

/**
 * v3.14.0 — Nach der Rücknahme einer Übernahme aus dem Posteingang beschreibt die Kurzfassung (`gist`) wieder den Stand
 * davor. Bis v3.13 stellte die Rücknahme am Dokument Status, Übernommenes und Zuordnung zurück, die gespeicherte
 * Kurzfassung blieb die der Übernahme: Die Liste sagte „passt zu deinen Daten“ mit der Kennung einer Rechnung, die es
 * nicht mehr gab, während Vorschau und „Zu tun“ zum Übernehmen rieten.
 *
 * Fall (erfunden): Jahresrechnung Gas für einen Zähler ohne Vertrag, über die KI ganz übernommen (Vertrag, Ablesungen,
 * Rechnung), dann im Verlauf zurückgenommen.
 */
final class McpUndoGistTest extends McpInboxTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // wie im App-Container: die Kurzfassung entsteht nach jedem Schreiben am Dokument
        $this->inbox->attachGist(new Gist($this->meters, $this->contracts, $this->consumption, $this->bills, $this->readings));
        $all = $this->store->read('gas/meters.json', []);
        $all[0]['devices'][0]['serial'] = InboxFixture::METER;
        $all[0]['devices'][0]['installed_on'] = '2020-01-01';
        $this->store->write('gas/meters.json', $all);
    }

    /** @return array<string,mixed>|null Kurzfassung des Dokuments in der Liste (`GET /api/inbox`), wie der Browser sie bekommt */
    private function listed(string $id): ?array
    {
        foreach ($this->inbox->list() as $s) if ($s['id'] === $id) return self::asJson($s['gist']);
        self::fail("nicht in der Liste: $id");
    }

    /** @return array<string,mixed>|null Kurzfassung der Vorschau (`GET /api/inbox/{id}/preview`), wie der Browser sie bekommt */
    private function previewed(string $id): ?array
    {
        return self::asJson($this->inbox->preview($id)['gist']);
    }

    /**
     * Wie in der Antwort: gespeichert wird 145.0 als 145 (JSON), frisch gerechnet bleibt es 145.0. Ohne den Zeitpunkt
     * der Rechnung (`computed_at`), der zwischen zwei Aufrufen eine Sekunde weiter sein kann.
     */
    private static function asJson(mixed $v): mixed
    {
        $v = json_decode((string)json_encode($v), true);
        if (is_array($v)) unset($v['computed_at']);
        return $v;
    }

    public function testAfterTheUndoTheListShowsTheGistOfThePreview(): void
    {
        $id = (string)$this->inbox->upload(InboxFixture::pdf('gist'), 'Jahresabrechnung.pdf')['id'];
        $this->callTool('read_document', ['document_id' => $id, 'type' => 'invoice', 'pages' => InboxFixture::invoicePages(),
            'fields' => InboxFixture::invoiceAnswer()], $this->writer());
        $before = $this->listed($id);
        self::assertNotNull($before);
        self::assertSame($this->previewed($id), $before, 'vor der Übernahme: Liste wie Vorschau');
        self::assertNull($before['check']['bill_id'] ?? null, 'noch keine Rechnung');

        $p = $this->callTool('propose_document', ['document_id' => $id], $this->writer());
        $act = (string)$this->callTool('apply_proposal', ['proposal_id' => $p['proposal_id'], 'summary' => $p['summary']], $this->writer())['activity_ids'][0];
        $bill = $this->inbox->get($id)['gist']['check']['bill_id'] ?? null;
        self::assertIsString($bill, 'nach der Übernahme: die Kurzfassung prüft die neue Rechnung');
        self::assertSame([$bill], array_column($this->bills->list('gas'), 'id'));
        self::assertNotSame([], $this->contracts->list('gas'), 'Vertrag aus der Rechnung angelegt');

        $u = $this->activity->undo($act);
        self::assertTrue($u['reverted']);
        self::assertSame([[], [], 'read', []], [$this->bills->list('gas'), $this->contracts->list('gas'), $this->inbox->get($id)['status'],
            $this->inbox->get($id)['applied'] ?? []], 'die Daten wie vor der Übernahme');

        // die gespeicherte Kurzfassung der Übernahme ist weg (datenmodell.md: „auch nach der Rücknahme … löscht das Feld“),
        // die Liste rechnet sie aus dem Dokument
        self::assertArrayNotHasKey('gist', $this->inbox->get($id));
        $after = $this->listed($id);
        self::assertSame($this->previewed($id), $after, 'nach der Rücknahme: Liste wie Vorschau');
        self::assertSame($before, $after, 'dieselbe Kurzfassung wie vor der Übernahme');
        self::assertNotSame($bill, $after['check']['bill_id'] ?? null, 'keine Rechnung, die es nicht mehr gibt');
    }
}
