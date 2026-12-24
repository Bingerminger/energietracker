<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Support\HttpServerTestCase;
use Energietracker\Tests\Support\PdfInspector;

/**
 * v3.15.0 (K5) — `POST /api/forecast/scenario/stages/report.pdf` über HTTP: ein PDF, Statuscodes wie `/stages`, `detail`
 * geprüft, und dass die Route nur liest (Lese-Schlüssel erlaubt).
 */
final class WorkshopReportEndpointTest extends HttpServerTestCase
{
    private function send(array|string $payload, string $query = '', array $headers = []): array
    {
        $r = $this->request('POST', '/api/forecast/scenario/stages/report.pdf' . $query, array_merge(['Content-Type: application/json'], $headers),
            // v3.15.0 — ein leeres Feld als leeres Objekt (`[]` ist eine Liste und kein Körper der Werkstatt)
            is_array($payload) ? ($payload === [] ? '{}' : json_encode($payload)) : $payload);
        $r['json'] = json_decode($r['body'], true);
        return $r;
    }

    public function testPdfStatusCodesAndReadOnlyKey(): void
    {
        $this->startServer();
        // frische Installation: kein Zähler mit Preis → ein Bericht mit dem Grund, kein Fehler
        $ok = $this->send(['detail' => 'short']);
        self::assertSame(200, $ok['status']);
        self::assertStringStartsWith('application/pdf', $ok['headers']['content-type'] ?? '');
        self::assertMatchesRegularExpression('/^attachment; filename="energietracker-werkstatt-\d{4}-\d{2}-\d{2}-kurz\.pdf"$/', $ok['headers']['content-disposition'] ?? '');
        self::assertSame([], PdfInspector::structureIssues($ok['body']));
        self::assertSame(1, PdfInspector::pageCount($ok['body']));
        $inline = $this->send([], '?inline=1&lang=en');
        self::assertSame(200, $inline['status']);
        self::assertStringStartsWith('inline; filename="energietracker-werkstatt-', $inline['headers']['content-disposition'] ?? '');
        self::assertContains('Workshop report', array_map(fn($b) => explode(' · ', $b['text'])[0], PdfInspector::textBoxes($inline['body'])), 'lang=en: Fußzeile englisch');

        foreach ([['detail' => 'lang'], ['detail' => 5], ['invest' => ['pv_kwp' => -3]]] as $in) {
            $bad = $this->send($in);
            self::assertSame([400, 'errors.forecast.paramInvalid'], [$bad['status'], $bad['json']['code'] ?? null], (string)json_encode($in));
        }
        self::assertSame(400, $this->send('kein json')['status']);
        self::assertSame(400, $this->send([1, 2])['status'], 'eine Liste ist kein Objekt');
        $nf = $this->send(['heat' => ['utility' => 'gas', 'meter_id' => 'm_gibtsnicht']]);
        self::assertSame([404, 'errors.meter.notFound'], [$nf['status'], $nf['json']['code'] ?? null]);

        $admin = $this->request('POST', '/api/session/password', ['Content-Type: application/json'], json_encode(['password' => 'geheim-123']));
        preg_match('/et_session=([^;]+)/', $admin['headers']['set-cookie'] ?? '', $m);
        $read = $this->json('POST', '/api/auth/keys', ['name' => 'Anzeige', 'scope' => 'read'], ['Cookie: et_session=' . ($m[1] ?? '')])['key'];
        self::assertSame(200, $this->send([], '', ["Authorization: Bearer $read"])['status'], 'liest nur: Lese-Schlüssel erlaubt');
    }
}
