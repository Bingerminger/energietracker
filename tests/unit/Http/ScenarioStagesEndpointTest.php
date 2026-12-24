<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Support\HttpServerTestCase;

/**
 * v3.15.0 (K1) — `POST /api/forecast/scenario/stages` über HTTP: Statuscodes, Fehler mit dem Pfad des Felds, und dass die
 * Route nur liest (Lese-Schlüssel erlaubt).
 */
final class ScenarioStagesEndpointTest extends HttpServerTestCase
{
    private function send(array|string $payload, array $headers = []): array
    {
        // v3.15.0 — ein leeres Feld als leeres Objekt (`[]` ist eine Liste und kein Körper der Werkstatt)
        $r = $this->request('POST', '/api/forecast/scenario/stages', array_merge(['Content-Type: application/json'], $headers),
            is_array($payload) ? ($payload === [] ? '{}' : json_encode($payload)) : $payload);
        $r['json'] = json_decode($r['body'], true);
        return $r;
    }

    public function testStatusCodesAndReadOnlyKey(): void
    {
        $this->startServer();
        // frische Installation: kein Zähler mit Preis → gültige Antwort ohne Rechnung, mit Grund
        $ok = $this->send([]);
        self::assertSame(200, $ok['status']);
        self::assertSame([false, 'no_priced_meter', 'stages'], [$ok['json']['data']['valid'], $ok['json']['data']['reason_code'], $ok['json']['data']['form']]);

        $bad = $this->send(['invest' => ['pv_kwp' => -3]]);
        self::assertSame([400, 'errors.forecast.paramInvalid'], [$bad['status'], $bad['json']['code'] ?? null]);
        self::assertStringContainsString('invest.pv_kwp', $bad['json']['error'] ?? '');
        self::assertSame(400, $this->send('kein json')['status']);
        self::assertSame(400, $this->send([1, 2])['status'], 'eine Liste ist kein Objekt');
        // v3.15.0 — die Meldungen nennen, was fehlt: eine Liste ist gültiges JSON, erwartet ist ein Objekt; eine Maßnahme ohne
        // `id` mit dem Pfad wie alle übrigen (`saving.…`)
        $list = $this->send([1, 2]);
        self::assertStringContainsString('object', $list['json']['error'] ?? '');
        self::assertStringNotContainsString('JSON', $list['json']['error'] ?? '');
        $m = $this->send(['saving' => ['measures' => [['label' => 'x', 'heat_pct' => 5]]]]);
        self::assertSame(400, $m['status']);
        self::assertStringContainsString('saving.measures[0].id', $m['json']['error'] ?? '');
        // v3.15.0 — wie die übrigen Endpunkte: eine leere Liste ist kein Objekt (`{}` bleibt das Haus heute), und eine Zahl mit
        // Dezimalkomma gilt („1,5“ wie 1.5, Input::decimal)
        self::assertSame(400, $this->send('[]')['status'], 'eine leere Liste ist kein Objekt');
        self::assertSame(200, $this->send('{}')['status'], 'ein leeres Objekt: das Haus heute');
        self::assertSame(200, $this->send(['saving' => ['room_delta' => '-1,5']])['status'], 'Dezimalkomma');
        self::assertSame($this->send(['saving' => ['room_delta' => -1.5]])['body'], $this->send(['saving' => ['room_delta' => '-1,5']])['body'], 'dasselbe wie -1.5');
        foreach ([['heat' => ['utility' => 'gas', 'meter_id' => 'm_gibtsnicht']], ['heat' => ['meter_id' => 'm_gibtsnicht']], ['power' => ['meter_id' => 'm_gibtsnicht']], ['water' => ['meter_id' => 'm_gibtsnicht']]] as $in) {
            $r = $this->send($in);
            self::assertSame([404, 'errors.meter.notFound'], [$r['status'], $r['json']['code'] ?? null], (string)json_encode($in));
        }

        $admin = $this->request('POST', '/api/session/password', ['Content-Type: application/json'], json_encode(['password' => 'geheim-123']));
        preg_match('/et_session=([^;]+)/', $admin['headers']['set-cookie'] ?? '', $m);
        $read = $this->json('POST', '/api/auth/keys', ['name' => 'Anzeige', 'scope' => 'read'], ['Cookie: et_session=' . ($m[1] ?? '')])['key'];
        self::assertSame(200, $this->send([], ["Authorization: Bearer $read"])['status']);
    }
}
