<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Support\HttpServerTestCase;

/**
 * v3.15.0 (W1) — `POST /api/forecast/scenario/household` über HTTP: Statuscodes, Fehlercodes mit dem Pfad des Felds,
 * und dass die Route nur liest (Lese-Schlüssel erlaubt, Schreiben bleibt gesperrt).
 */
final class ScenarioHouseholdEndpointTest extends HttpServerTestCase
{
    private function send(array|string|null $payload, array $headers = []): array
    {
        // v3.15.0 — ein leeres Feld als leeres Objekt (`[]` ist eine Liste und kein Körper der Werkstatt)
        $body = is_array($payload) ? ($payload === [] ? '{}' : json_encode($payload)) : $payload;
        $r = $this->request('POST', '/api/forecast/scenario/household', array_merge(['Content-Type: application/json'], $headers), $body);
        $r['json'] = json_decode($r['body'], true);
        return $r;
    }

    public function testStatusCodesAndReadOnlyKey(): void
    {
        $this->startServer();
        $gas = $this->json('POST', '/api/utility/gas/meters', ['name' => 'Gas'])['id'] ?? null;
        self::assertIsString($gas);

        // frische Installation: Zähler ohne Ablesungen → gültige Antwort ohne Rechnung
        $ok = $this->send(['heat' => ['utility' => 'gas', 'meter_id' => $gas, 'replace' => ['to' => 'heat_pump']]]);
        self::assertSame(200, $ok['status']);
        self::assertSame([false, 'too_few_months', 'household'], [$ok['json']['data']['valid'], $ok['json']['data']['reason_code'], $ok['json']['data']['form']]);
        // ohne Heizung: das Haus heute, gültig
        $none = $this->send([]);
        self::assertSame(200, $none['status']);
        self::assertTrue($none['json']['data']['valid']);
        self::assertSame('normal_year', $none['json']['data']['basis']);

        $bad = $this->send(['heat' => ['utility' => 'gas', 'meter_id' => $gas, 'replace' => ['to' => 'heat_pump', 'jaz' => 12]]]);
        self::assertSame(400, $bad['status']);
        self::assertSame('errors.forecast.paramInvalid', $bad['json']['code'] ?? null);
        self::assertStringContainsString('heat.replace.jaz', $bad['json']['error'] ?? '');
        self::assertSame(400, $this->send('kein json')['status']);
        self::assertSame(400, $this->send([1, 2])['status'], 'eine Liste ist kein Objekt');

        $missing = $this->send(['heat' => ['utility' => 'gas', 'meter_id' => 'm_gibtsnicht']]);
        self::assertSame(404, $missing['status']);
        self::assertSame('errors.meter.notFound', $missing['json']['code'] ?? null);
        $power = $this->send(['power' => ['meter_id' => 'm_gibtsnicht']]);
        self::assertSame([404, 'errors.meter.notFound'], [$power['status'], $power['json']['code'] ?? null], 'übersetzte Meldung mit stabilem Code');

        // Lese-Schlüssel: die Route schreibt nichts und ist erlaubt; Schreiben bleibt gesperrt
        $admin = $this->request('POST', '/api/session/password', ['Content-Type: application/json'], json_encode(['password' => 'geheim-123']));
        preg_match('/et_session=([^;]+)/', $admin['headers']['set-cookie'] ?? '', $m);
        $cookie = ['Cookie: et_session=' . ($m[1] ?? '')];
        $read = $this->json('POST', '/api/auth/keys', ['name' => 'Anzeige', 'scope' => 'read'], $cookie)['key'];
        self::assertSame(200, $this->send([], ["Authorization: Bearer $read"])['status']);
        $w = $this->request('POST', '/api/reminders', ['Content-Type: application/json', "Authorization: Bearer $read"],
            json_encode(['title' => 'x', 'category' => 'custom', 'next_due' => $this->appToday(), 'recurrence' => 'yearly']));
        self::assertSame(403, $w['status']);
    }
}
