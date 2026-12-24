<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Support\HttpServerTestCase;

/**
 * v3.15.0 (K4) — `POST /api/forecast/scenario/stages/uncertainty` über HTTP: Statuscodes, Fehler mit dem Pfad des Felds
 * (auch in `uncertainty.sd`), und dass die Route nur liest (Lese-Schlüssel erlaubt).
 */
final class ScenarioUncertaintyEndpointTest extends HttpServerTestCase
{
    private function send(array|string $payload, array $headers = []): array
    {
        $r = $this->request('POST', '/api/forecast/scenario/stages/uncertainty', array_merge(['Content-Type: application/json'], $headers),
            // v3.15.0 — ein leeres Feld als leeres Objekt (`[]` ist eine Liste und kein Körper der Werkstatt)
            is_array($payload) ? ($payload === [] ? '{}' : json_encode($payload)) : $payload);
        $r['json'] = json_decode($r['body'], true);
        return $r;
    }

    public function testStatusCodesAndReadOnlyKey(): void
    {
        $this->startServer();
        // frische Installation: kein Zähler mit Preis → gültige Antwort ohne Rechnung, mit Grund und fester Form
        $ok = $this->send([]);
        self::assertSame(200, $ok['status']);
        $d = $ok['json']['data'];
        self::assertSame([false, 'no_priced_meter', 'stages_uncertainty', 1024, 8, 1], [$d['valid'], $d['reason_code'], $d['form'], $d['n'], $d['r'], $d['seed']]);
        self::assertSame([[], [], []], [$d['dims'], $d['variants'], $d['tornado']]);

        $bad = $this->send(['invest' => ['pv_kwp' => -3]]);
        self::assertSame([400, 'errors.forecast.paramInvalid'], [$bad['status'], $bad['json']['code'] ?? null]);
        self::assertStringContainsString('invest.pv_kwp', $bad['json']['error'] ?? '');
        foreach ([['uncertainty' => ['sd' => ['jaz' => -0.1]]], ['uncertainty' => ['sd' => ['wetter' => 1]]], ['uncertainty' => ['sd' => [1, 2]]], ['uncertainty' => 'viel']] as $in) {
            $r = $this->send($in);
            self::assertSame([400, 'errors.forecast.paramInvalid'], [$r['status'], $r['json']['code'] ?? null], (string)json_encode($in));
            self::assertStringContainsString('uncertainty', $r['json']['error'] ?? '');
        }
        self::assertSame(400, $this->send('kein json')['status']);
        self::assertSame(400, $this->send([1, 2])['status'], 'eine Liste ist kein Objekt');
        $r = $this->send(['heat' => ['utility' => 'gas', 'meter_id' => 'm_gibtsnicht']]);
        self::assertSame([404, 'errors.meter.notFound'], [$r['status'], $r['json']['code'] ?? null]);

        $admin = $this->request('POST', '/api/session/password', ['Content-Type: application/json'], json_encode(['password' => 'geheim-123']));
        preg_match('/et_session=([^;]+)/', $admin['headers']['set-cookie'] ?? '', $m);
        $read = $this->json('POST', '/api/auth/keys', ['name' => 'Anzeige', 'scope' => 'read'], ['Cookie: et_session=' . ($m[1] ?? '')])['key'];
        self::assertSame(200, $this->send([], ["Authorization: Bearer $read"])['status']);
    }
}
