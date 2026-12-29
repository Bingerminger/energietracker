<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.1 (#142) — eine von Hand geänderte Sicherung bringt in einem Textfeld eines Belegs oder eines Eintrags im
 * Posteingang eine Liste mit. Bis v3.15.0 antworteten danach „Dokumente“ und Posteingang mit 500, und mit einer Liste in
 * `created_at` scheiterte jede Sicherung, also auch das Einspielen der heilen. Jetzt gilt so ein Wert beim Lesen als nicht
 * eingetragen; die Regeln des Imports bleiben, die Datei bleibt, wie sie ist.
 */
#[CoversNothing]
final class DocumentsWithUnusableTextTest extends HttpServerTestCase
{
    protected bool $defaultMeters = false;

    /** @return array{status:int, body:string, data:mixed, code:?string} */
    private function call(string $method, string $path, mixed $payload = null): array
    {
        $r = $this->request($method, $path, ['Content-Type: application/json', "Origin: {$this->base}", 'X-ET-Language: de'],
            $payload === null ? null : (is_string($payload) ? $payload : json_encode($payload)));
        $j = json_decode($r['body'], true);
        return ['status' => $r['status'], 'body' => $r['body'], 'data' => $j['data'] ?? null, 'code' => $j['code'] ?? null];
    }

    /** Ein Haushalt mit einem Dokument im Posteingang. @return array<string,mixed> die heile Sicherung */
    private function withDocument(): array
    {
        $this->startServer(['language' => 'de']);
        $up = $this->request('POST', '/api/inbox?name=brief.pdf', ['Content-Type: application/pdf', "Origin: {$this->base}"], "%PDF-1.4\nbrief\n%%EOF\n");
        self::assertSame(201, $up['status'], $up['body']);
        $e = $this->request('GET', '/api/backup/export');
        return (array)json_decode($e['body'], true)['data'];
    }

    /** @return array<string, array{0:string, 1:string}> Topf, Feld */
    public static function fields(): array
    {
        $out = [];
        foreach (['attachments' => ['label', 'original_name', 'created_at', 'unlinked_at', 'unlinked_from'],
                  'inbox' => ['name', 'created_at', 'updated_at', 'queued_at', 'type', 'unlinked_reason']] as $pot => $fields) {
            foreach ($fields as $f) $out["$pot.$f"] = [$pot, $f];
        }
        return $out;
    }

    #[DataProvider('fields')]
    public function testAListInATextFieldBreaksNeitherTheListsNorTheBackups(string $pot, string $field): void
    {
        $good = $this->withDocument();
        $bad = $good;
        $bad[$pot][0][$field] = ['a'];
        if ($field === 'queued_at') $bad[$pot][0]['status'] = 'queued';
        // „ohne Bezug“ wird aufgeräumt: So liest der Weg auch `unlinked_at` und `created_at`
        if ($pot === 'attachments') $bad['attachments'][0]['ref'] = null;
        $in = $this->call('POST', '/api/backup/import', $bad);
        self::assertSame([200, []], [$in['status'], $in['data']['problems'] ?? null], 'die Regeln des Imports bleiben: ' . substr($in['body'], 0, 300));

        $id = (string)$good['inbox'][0]['id'];
        $att = (string)$good['attachments'][0]['id'];
        foreach (['/api/documents', '/api/inbox', "/api/inbox/$id", '/api/attachments', '/api/inbox/review', '/api/agenda?days=30'] as $path) {
            $r = $this->call('GET', $path);
            self::assertSame(200, $r['status'], "$path: " . substr($r['body'], 0, 300));
        }
        self::assertSame([$att], array_column($this->call('GET', '/api/documents')['data']['documents'], 'attachment_id'), 'das Dokument bleibt sichtbar');
        self::assertSame(200, $this->call('POST', '/api/backup/snapshot')['status'], 'sichern geht');
        $more = $this->request('POST', '/api/attachments?kind=other&name=neu.pdf', ['Content-Type: application/pdf', "Origin: {$this->base}"], "%PDF-1.4\nneu\n%%EOF\n");
        self::assertSame(201, $more['status'], $more['body']);
        self::assertFileExists($this->dataDir . "/attachments/$att.pdf", 'ohne lesbares Datum räumt nichts die Datei weg');
        // ein Schreiben daneben lässt den gespeicherten Wert, wie er ist
        $rows = json_decode((string)file_get_contents($this->dataDir . '/attachments.json'), true);
        if ($pot === 'attachments') self::assertSame(['a'], $rows[0][$field], 'die Datei bleibt, wie sie ist');
        self::assertSame(200, $this->call('POST', '/api/backup/import', $good)['status'], 'die heile Sicherung spielt sich ein');
        self::assertSame(200, $this->call('PATCH', "/api/documents/$att", ['label' => 'Brief vom Versorger'])['status']);
        self::assertSame('Brief vom Versorger', $this->call('GET', '/api/documents')['data']['documents'][0]['title']);
    }

    /** Auch bearbeiten und löschen gehen, während der Wert noch dasteht. */
    public function testTheDocumentCanStillBeChangedAndDeleted(): void
    {
        $good = $this->withDocument();
        $id = (string)$good['inbox'][0]['id'];
        // ausgelesen: Dann rechnet jede Änderung auch die Marken und die Kernaussage neu
        $good['inbox'][0] = ['status' => 'read', 'type' => 'invoice', 'extraction' => ['provider' => 'local', 'model' => 'test', 'schema_version' => 1, 'type' => 'invoice',
            'fields' => ['supplier' => ['value' => 'Stadtwerke Musterstadt', 'quote' => 'Stadtwerke Musterstadt', 'page' => 1, 'check' => false, 'reasons' => []]], 'flags' => 0]] + $good['inbox'][0];
        foreach (['created_at', 'type', 'name', 'updated_at'] as $field) {
            $bad = $good;
            $bad['inbox'][0][$field] = ['a'];
            $bad['attachments'][0]['label'] = ['a'];
            self::assertSame(200, $this->call('POST', '/api/backup/import', $bad)['status'], $field);
            foreach ([['assignment' => ['utility' => 'strom']], ['status' => 'filed'], ['type' => 'dunning'], ['type' => 'invoice', 'status' => 'new']] as $patch) {
                $r = $this->call('PATCH', "/api/inbox/$id", $patch);
                self::assertSame(200, $r['status'], "$field, " . json_encode($patch) . ': ' . $r['body']);
            }
        }
        self::assertSame(200, $this->call('DELETE', "/api/inbox/$id?confirm=1")['status']);
        self::assertSame([], $this->call('GET', '/api/documents')['data']['documents']);
    }
}
