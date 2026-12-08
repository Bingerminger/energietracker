<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.14.0 — Balkonkraftwerk im Einrichtungsassistenten: `POST /api/household/setup` mit `plug_in: true` legt den Zähler
 * der PV-Erzeugung mit dem Haken „Balkonkraftwerk (Steckersolargerät, ohne Einspeisezähler)“ an, dasselbe Feld wie der
 * Dialog „Neuer Zähler“ (`plug_in`). Einen Einspeisezähler gibt es dabei nicht. Nur für einen neuen Zähler: ein
 * vorhandener bleibt, wie er ist (idempotent, ändert keinen bestehenden PV-Haushalt). Ohne gewählte PV-Erzeugung ist die
 * Angabe ein Fehler (400), kein stilles Weglassen.
 */
#[CoversNothing]
final class HouseholdSetupPlugInTest extends HttpServerTestCase
{
    protected bool $defaultMeters = false;

    /** @return array{status:int, body:string, data:mixed, code:?string} */
    private function call(string $method, string $path, mixed $payload = null): array
    {
        $r = $this->request($method, $path, ['Content-Type: application/json', "Origin: {$this->base}"],
            $payload === null ? null : json_encode($payload));
        $j = json_decode($r['body'], true);
        return ['status' => $r['status'], 'body' => $r['body'], 'data' => $j['data'] ?? null, 'code' => $j['code'] ?? null];
    }

    public function testABalconySystemGetsOnlyTheGenerationMeterWithTheFlag(): void
    {
        $this->startServer(['language' => 'de']);
        $r = $this->call('POST', '/api/household/setup', ['utilities' => ['strom', 'pv_erzeugung'], 'plug_in' => true]);
        self::assertSame(200, $r['status'], $r['body']);
        self::assertSame(['strom', 'pv_erzeugung'], array_column($r['data']['created'], 'utility'));
        self::assertSame(['strom', 'pv_erzeugung'], $r['data']['active_utilities'], 'keine PV-Einspeisung');
        $gen = $this->json('GET', '/api/utility/pv_erzeugung/meters');
        self::assertCount(1, $gen);
        self::assertTrue($gen[0]['plug_in'] ?? null, 'Haken „Balkonkraftwerk“ am Zähler wie im Zählerdialog');
        self::assertSame([], $this->json('GET', '/api/utility/pv_einspeisung/meters'), 'kein Einspeisezähler');
        self::assertArrayNotHasKey('plug_in', $this->json('GET', '/api/utility/strom/meters')[0], 'der Haken gehört nur an die Erzeugung');

        // derselbe Aufruf noch einmal legt nichts an und ändert nichts
        $again = $this->call('POST', '/api/household/setup', ['utilities' => ['strom', 'pv_erzeugung'], 'plug_in' => true]);
        self::assertSame([200, []], [$again['status'], $again['data']['created']], $again['body']);
        self::assertCount(1, $this->json('GET', '/api/utility/pv_erzeugung/meters'));
    }

    public function testWithoutTheFlagTheGenerationMeterStaysAsBefore(): void
    {
        foreach ([[], ['plug_in' => false], ['plug_in' => null]] as $extra) {
            $this->stopServer();
            $this->startServer(['language' => 'de']);
            $r =$this->call('POST', '/api/household/setup', ['utilities' => ['strom', 'pv_einspeisung', 'pv_erzeugung']] + $extra);
            self::assertSame(200, $r['status'], json_encode($extra) . ' ' . $r['body']);
            $gen = $this->json('GET', '/api/utility/pv_erzeugung/meters');
            self::assertCount(1, $gen, json_encode($extra));
            self::assertArrayNotHasKey('plug_in', $gen[0], json_encode($extra) . ': PV-Anlage ohne Haken wie bisher');
            self::assertCount(1, $this->json('GET', '/api/utility/pv_einspeisung/meters'), json_encode($extra));
        }
    }

    /** Ein vorhandener Zähler der Erzeugung bleibt, wie er ist: Die Einrichtung ergänzt nur und setzt keinen Haken nachträglich. */
    public function testAnExistingGenerationMeterIsNotChanged(): void
    {
        $this->startServer(['language' => 'de']);
        $first = $this->call('POST', '/api/household/setup', ['utilities' => ['strom', 'pv_einspeisung', 'pv_erzeugung']]);
        self::assertSame(200, $first['status'], $first['body']);
        $before = $this->json('GET', '/api/utility/pv_erzeugung/meters');
        $r = $this->call('POST', '/api/household/setup', ['utilities' => ['strom', 'pv_erzeugung'], 'plug_in' => true]);
        self::assertSame(200, $r['status'], $r['body']);
        self::assertSame([], $r['data']['created']);
        self::assertSame($before, $this->json('GET', '/api/utility/pv_erzeugung/meters'), 'kein Haken am vorhandenen Zähler');
        self::assertContains('pv_einspeisung', $r['data']['kept'], 'die Einspeisung mit Zähler bleibt eingeschaltet');
    }

    public function testTheFlagWithoutGenerationOrInAnotherShapeIs400(): void
    {
        $this->startServer(['language' => 'de']);
        foreach ([
            [['utilities' => ['strom'], 'plug_in' => true], 'errors.household.plugInNotChosen'],
            [['utilities' => ['strom', 'pv_einspeisung'], 'plug_in' => true], 'errors.household.plugInNotChosen'],
            [['utilities' => ['strom', 'pv_erzeugung'], 'plug_in' => 'vielleicht'], 'errors.common.boolExpected'],
            [['utilities' => ['strom', 'pv_erzeugung'], 'plug_in' => ['ja']], 'errors.common.boolExpected'],
        ] as [$body, $code]) {
            $r = $this->call('POST', '/api/household/setup', $body);
            self::assertSame([400, $code], [$r['status'], $r['code']], json_encode($body) . ' ' . $r['body']);
        }
        foreach (['strom', 'pv_einspeisung', 'pv_erzeugung'] as $u) self::assertSame([], $this->json('GET', "/api/utility/$u/meters"), "$u: nichts angelegt");
        $msg = json_decode($this->call('POST', '/api/household/setup', ['utilities' => ['strom'], 'plug_in' => true])['body'], true)['error'] ?? '';
        self::assertStringContainsString('PV-Erzeugung', $msg, 'die Meldung nennt die Verbrauchsart');
    }
}
