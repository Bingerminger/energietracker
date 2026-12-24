<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Services\AgendaService;
use Energietracker\Services\ClimateNormalService;
use Energietracker\Services\DemoService;
use Energietracker\Services\ReportModelService;
use Energietracker\Storage\JsonStore;
use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.15.0 (#112) — Liegt ohne geladenes Beispiel **genau** das Klimanormal der Beispielhaushalte im Datenordner und rechnet
 * am eingestellten Standort, zeigt „Zu tun“ den Hinweis „Das Klimanormal stammt vermutlich aus dem Beispielhaushalt. Bitte
 * Standort prüfen.“ mit dem Weg zum Standort (Art `climate_normal_sample`). So bleibt es nach dem Verlassen eines Beispiels
 * vor v3.15 zurück und nach „Ganz leer“ im Beispiel. Gleich heißt gleich: jedes Feld samt Zeitpunkt des Abrufs, keine
 * Ähnlichkeit; ein eigener Abruf am selben Ort zeigt nichts.
 */
#[CoversNothing]
final class ClimateNormalSampleHintTest extends HttpServerTestCase
{
    protected bool $defaultMeters = false;

    private const KIND = 'climate_normal_sample';

    /** @return array<string,mixed> das Normal der Beispieldaten (Leipzig) */
    private static function sample(): array
    {
        return json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/demo-data/' . ClimateNormalService::FILE), true);
    }

    /** @return array{status:int, body:string, data:mixed} */
    private function call(string $method, string $path, mixed $payload = null): array
    {
        $r = $this->request($method, $path, ['Content-Type: application/json', "Origin: {$this->base}", 'X-ET-Language: de'],
            $payload === null ? null : json_encode($payload));
        $j = json_decode($r['body'], true);
        return ['status' => $r['status'], 'body' => $r['body'], 'data' => $j['data'] ?? null];
    }

    /** @return array<string,mixed>|null der Hinweis in der Agenda, sonst null */
    private function hint(): ?array
    {
        $r = $this->call('GET', '/api/agenda?days=90');
        self::assertSame(200, $r['status'], $r['body']);
        foreach ($r['data']['events'] ?? [] as $e) if (($e['kind'] ?? '') === self::KIND) return $e;
        return null;
    }

    /** Ein eigener kleiner Haushalt: Strom mit zwei Ständen, Einrichtung fertig; Standort = Vorgabe des Landes (Leipzig). */
    private function own(): void
    {
        $setup = $this->call('POST', '/api/household/setup', ['utilities' => ['strom']]);
        self::assertSame(200, $setup['status'], $setup['body']);
        $id = (string)$setup['data']['created'][0]['id'];
        foreach (['2025-01-01' => 1000, '2025-03-01' => 1450] as $d => $c) {
            self::assertSame(201, $this->call('POST', '/api/utility/strom/readings', ['meter_id' => $id, 'date' => $d, 'counter' => $c])['status']);
        }
        self::assertSame(200, $this->call('PATCH', '/api/settings', ['setup_pending' => false])['status']);
    }

    /** @param array<string,mixed> $normal */
    private function writeNormal(array $normal): void
    {
        (new JsonStore($this->dataDir))->write(ClimateNormalService::FILE, $normal);
    }

    public function testTheExactSampleNormalWithoutASampleShowsTheHintWithTheWayToTheLocation(): void
    {
        $this->startServer(['language' => 'de']);
        $this->own();
        self::assertNull($this->hint(), 'Vorbedingung: ohne Normal kein Hinweis');
        $this->writeNormal(self::sample());
        $h = $this->hint();
        self::assertNotNull($h, 'genau das Normal der Beispiele, kein Beispiel geladen, Standort Leipzig');
        $day = substr((string)self::sample()['fetched_at'], 0, 10);
        self::assertSame(['Das Klimanormal stammt vermutlich aus dem Beispielhaushalt. Bitte Standort prüfen.', '#/connections/weather', true, true,
            self::KIND . '@' . $day, ['fetched_on' => $day]],
            [$h['title'], $h['href'], $h['due_now'], $h['can_mark_done'], $h['occurrence'], $h['ref']]);
        $todo = $this->json('GET', '/api/todo');
        self::assertContains(self::KIND, array_column((array)($todo['items'] ?? $todo), 'kind'), 'auch in Home Assistant unter „Zu tun“');
        self::assertContains(self::KIND, AgendaService::UNDATED_KINDS, 'kein Termin im Kalender');
        self::assertContains(self::KIND, ReportModelService::AGENDA_NOT_DATES, 'kein Termin im Jahresbericht');
    }

    /** Keine Ähnlichkeit: ein Wert anders, ein eigener Abruf (anderer Zeitpunkt) oder ein fehlendes Feld zeigt nichts. */
    public function testASimilarNormalShowsNothing(): void
    {
        $this->startServer(['language' => 'de']);
        $this->own();
        $n = self::sample();
        $n['hdd']['15.0']['mean'][0] += 0.01;
        $this->writeNormal($n);
        self::assertNull($this->hint(), 'ein Wert um 0,01 anders');
        $this->writeNormal(['fetched_at' => '2026-12-01T10:00:00+01:00'] + self::sample());
        self::assertNull($this->hint(), 'eigener Abruf am Ort der Beispiele');
        $n = self::sample();
        unset($n['days']);
        $this->writeNormal($n);
        self::assertNull($this->hint(), 'ein Feld fehlt');
    }

    /**
     * Der Fingerabdruck ist das mitgelieferte Normal selbst. Ausgeliefert wurde es bisher in einer Fassung (v3.14.0, seitdem
     * unverändert, ebenso JsonStore und ClimateNormalService::save, die es ablegen). Bekommt es eine neue Fassung, erkennt
     * der Hinweis die alte nicht mehr: Dann muss die alte als zweiter Fingerabdruck bleiben (Zurückgelassenes aus v3.14).
     */
    public function testTheShippedSampleNormalIsStillTheOneOfV314(): void
    {
        self::assertSame('3259275f8b2db367590df79efe4c8852132df98f0380180db3e69b5cc9cd0e3e',
            hash_file('sha256', dirname(__DIR__, 3) . '/demo-data/' . ClimateNormalService::FILE),
            'neue Fassung des Normals der Beispiele: die von v3.14.0 als zweiten Fingerabdruck behalten (DemoService::sampleClimateNormal)');
    }

    public function testTheSampleNormalAtAnotherLocationShowsNothing(): void
    {
        $this->startServer(['language' => 'de']);
        $this->own();
        self::assertSame(200, $this->call('PATCH', '/api/settings', ['location_name' => 'Musterstadt', 'latitude' => 50.1, 'longitude' => 8.6])['status']);
        $this->writeNormal(self::sample());
        self::assertNull($this->hint(), 'rechnet am eingestellten Ort nicht mit (ClimateNormalService::get), also kein Hinweis');
    }

    /** Im Beispiel ist das Normal der Beispiele richtig; der Rückweg seit v3.15 bringt das eigene (oder keins) zurück. */
    public function testWhileASampleIsLoadedAndAfterLeavingItNothing(): void
    {
        $this->startServer(['language' => 'de']);
        $this->own();
        self::assertSame(200, $this->call('POST', '/api/demo/import', ['force' => true, 'persona' => 'mieterin'])['status']);
        self::assertSame(self::sample(), json_decode((string)file_get_contents($this->dataDir . '/' . ClimateNormalService::FILE), true),
            'Vorbedingung: das Normal der Beispiele liegt da');
        self::assertNull($this->hint(), 'Beispiel geladen');
        self::assertSame(200, $this->call('POST', '/api/demo/leave', ['to' => 'before'])['status']);
        self::assertNull($this->hint(), 'verlassen: kein Normal der Beispiele mehr');
    }

    /**
     * Die beiden Wege, auf denen das Normal der Beispiele ohne Markierung liegen bleibt: Verlassen mit einer Markierung von
     * vor v3.15 (ohne `climate_normal`) und „Ganz leer“ im Beispiel. Abgehakt bleibt der Hinweis erledigt.
     */
    public function testTheSampleNormalLeftBehindShowsTheHintUntilTickedOff(): void
    {
        $this->startServer(['language' => 'de']);
        $this->own();
        self::assertSame(200, $this->call('POST', '/api/demo/import', ['force' => true, 'persona' => 'mieterin'])['status']);
        $store = new JsonStore($this->dataDir);
        $s = $store->read('settings.json', []);
        unset($s[DemoService::MARKER]['climate_normal']);
        $store->write('settings.json', $s);
        $store->delete(DemoService::CLIMATE_BEFORE);
        self::assertSame(200, $this->call('POST', '/api/demo/leave', ['to' => 'before'])['status']);
        $h = $this->hint();
        self::assertNotNull($h, 'Verlassen mit einer Markierung von vor v3.15');

        $done = $this->call('POST', '/api/agenda/done', ['uid' => $h['uid'], 'occurrence' => $h['occurrence']]);
        self::assertSame(201, $done['status'], $done['body']);
        $after = $this->hint();
        self::assertNotNull($after['done'] ?? null, 'erledigt');
        self::assertFalse($after['due_now'], 'nicht mehr unter „Zu tun“');

        $this->startServer(['language' => 'de']);
        $this->own();
        self::assertSame(200, $this->call('POST', '/api/demo/import', ['force' => true, 'persona' => 'mieterin'])['status']);
        $r = $this->call('POST', '/api/household/reset', ['mode' => 'empty', 'confirm' => 'NEU']);
        self::assertSame(200, $r['status'], $r['body']);
        self::assertNotNull($this->hint(), '„Ganz leer“ im Beispiel lässt das Normal, wie es ist');
    }
}
