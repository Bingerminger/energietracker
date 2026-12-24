<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Services\AttachmentServiceTest;
use Energietracker\Tests\Support\HttpServerTestCase;

/**
 * v3.15.0 (#93) — Foto an einen gespeicherten Stand hängen. Die Oberfläche schickt dafür nur `{attachment_id}`
 * (`public/js/components/reading-photo.js`, `photoPatch`). Über die Route ändert sich am Stand nichts außer dem Foto:
 * Stand, Datum, Notiz, „geschätzt“, Herkunft, Uhrzeit, „gemeldet am“, „Stand ist richtig“, „nur für die Abrechnung“
 * und das Gerät (Zähler ohne Tausch) bleiben. Der Beleg hängt danach am Stand; „Foto entfernen“ löst ihn wieder, der
 * Rest bleibt auch dann.
 */
final class ReadingPhotoLaterTest extends HttpServerTestCase
{
    /** @return array<string,mixed> der Stand mit dieser ID, wie GET …/readings ihn liefert */
    private function reading(string $meter, string $id): array
    {
        foreach ((array)$this->json('GET', "/api/utility/gas/readings?meter_id=$meter") as $r) {
            if (($r['id'] ?? null) === $id) return $r;
        }
        self::fail("Stand $id fehlt");
    }

    public function testAddingAPhotoLaterChangesNothingButThePhoto(): void
    {
        $this->startServer();
        $origin = ["Origin: {$this->base}"];
        $meter = (string)($this->json('GET', '/api/utility/gas/meters')[0]['id'] ?? '');
        self::assertNotSame('', $meter);
        // ein Stand wie aus dem CSV-Import, mit allem, was ein Stand tragen kann
        $created = $this->json('POST', '/api/utility/gas/readings', [
            'meter_id' => $meter, 'date' => '2025-03-01', 'counter' => 1234.5, 'note' => 'aus der Datei', 'is_estimated' => true,
            'source' => 'csv', 'time_of_day' => '07:15', 'reported_on' => '2025-03-02', 'is_billing_only' => true,
        ], $origin);
        $id = (string)($created['id'] ?? '');
        self::assertNotSame('', $id);
        $this->json('PATCH', "/api/utility/gas/readings/$id", ['is_verified' => true], $origin);
        $before = $this->reading($meter, $id);
        self::assertSame(['csv', '07:15', '2025-03-02', true, true, true, 'aus der Datei'],
            [$before['source'] ?? null, $before['time_of_day'] ?? null, $before['reported_on'] ?? null, $before['is_estimated'] ?? null,
             $before['is_billing_only'] ?? null, $before['is_verified'] ?? null, $before['note'] ?? null], 'Ausgangslage vollständig');
        self::assertArrayNotHasKey('attachment_id', $before);

        $up = $this->request('POST', '/api/attachments?kind=reading_photo', array_merge($origin, ['Content-Type: image/jpeg']), AttachmentServiceTest::JPEG);
        self::assertSame(201, $up['status'], $up['body']);
        $att = (string)(json_decode($up['body'], true)['data']['id'] ?? '');

        // genau das, was die Oberfläche schickt
        $r = $this->request('PATCH', "/api/utility/gas/readings/$id", array_merge($origin, ['Content-Type: application/json']),
            json_encode(['attachment_id' => $att]));
        self::assertSame(200, $r['status'], $r['body']);
        $after = $this->reading($meter, $id);
        self::assertSame($att, $after['attachment_id'] ?? null);
        $rest = $after;
        unset($rest['attachment_id']);
        self::assertSame($before, $rest, 'außer dem Foto bleibt der Stand, wie er war');

        // der Beleg hängt an diesem Stand und lässt sich laden
        $index = (array)($this->json('GET', '/api/attachments')['attachments'] ?? []);
        $entry = array_values(array_filter($index, fn($a) => ($a['id'] ?? null) === $att))[0] ?? [];
        self::assertSame(['type' => 'reading', 'utility' => 'gas', 'id' => $id], $entry['ref'] ?? null);
        self::assertSame(200, $this->request('GET', "/api/attachments/$att")['status']);

        // „Foto entfernen“ löst es wieder; auch dann bleibt der Rest
        $this->json('PATCH', "/api/utility/gas/readings/$id", ['attachment_id' => null], $origin);
        self::assertSame($before, $this->reading($meter, $id));
    }
}
