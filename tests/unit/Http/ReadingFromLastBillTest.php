<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.14.0 (Tor) — „Stand von der letzten Rechnung“ gleich beim ersten Stand: `POST /api/utility/{u}/readings` nimmt
 * additiv `previous {date, counter}`, einen früheren Stand desselben Zählers. Beide entstehen in einem Stapel (alles oder
 * nichts), mit denselben Prüfungen wie jeder Stand; der frühere muss vor dem Stand liegen (sonst 400
 * `errors.reading.previousNotEarlier`, nichts geschrieben). Damit gibt es am ersten Tag Verbrauch, ohne auf den nächsten
 * Stand zu warten (die Seite „Zählerstände“ schickt ihn mit, views/readings-entry.js). Erfundene Werte.
 */
#[CoversNothing]
final class ReadingFromLastBillTest extends HttpServerTestCase
{
    protected bool $defaultMeters = false;

    /** @return array{status:int, body:array<string,mixed>} */
    private function post(string $path, array $payload): array
    {
        $r = $this->request('POST', $path, ['Content-Type: application/json', "Origin: {$this->base}", 'X-ET-Language: de'], (string)json_encode($payload));
        return ['status' => $r['status'], 'body' => (array)json_decode($r['body'], true)];
    }

    /** Ein neues Haus mit Strom wie nach dem Assistenten; die Kennung des Zählers. */
    private function newHouse(): string
    {
        $this->startServer(['language' => 'de'], ['ET_WEATHER' => 'off']);
        self::assertSame(200, $this->post('/api/household/setup', ['utilities' => ['strom']])['status']);
        return (string)$this->json('GET', '/api/utility/strom/meters')[0]['id'];
    }

    private static function day(int $offset): string
    {
        return date('Y-m-d', strtotime("$offset days"));
    }

    public function testTheReadingFromTheLastBillComesWithTheFirstAndGivesConsumptionOnTheFirstDay(): void
    {
        $id = $this->newHouse();
        $today = self::day(0);
        $bill = self::day(-365);
        $r = $this->post('/api/utility/strom/readings', ['meter_id' => $id, 'date' => $today, 'counter' => 12345,
            'previous' => ['date' => $bill, 'counter' => '9845']]);
        self::assertSame(201, $r['status'], json_encode($r['body']));
        self::assertSame($today, $r['body']['data']['date'] ?? null);
        self::assertSame($bill, $r['body']['data']['previous']['date'] ?? null, 'der frühere Stand steht in der Antwort');
        $all = (array)$this->json('GET', "/api/utility/strom/readings?meter_id=$id");
        self::assertSame([[$bill, 9845.0], [$today, 12345.0]], array_map(fn(array $x): array => [$x['date'], (float)$x['counter']], $all));
        // Verbrauch am ersten Tag: 12345 − 9845 = 2500 kWh über die Monate zwischen beiden Ständen
        $months = (array)($this->json('GET', '/api/utility/strom/consumption')['monthly_total'] ?? []);
        self::assertGreaterThan(1, count($months));
        self::assertEqualsWithDelta(2500.0, array_sum(array_map(fn(array $m): float => (float)$m['kwh'], $months)), 0.5);
        // ohne `previous`: ein Stand wie bisher
        $other = $this->post('/api/utility/strom/readings', ['meter_id' => $id, 'date' => self::day(-30), 'counter' => 12000]);
        self::assertSame(201, $other['status']);
        self::assertArrayNotHasKey('previous', $other['body']['data']);
    }

    public function testTheEarlierReadingMustBeEarlierAndNothingIsWrittenOtherwise(): void
    {
        $id = $this->newHouse();
        $today = self::day(0);
        $installed = $this->json('GET', '/api/utility/strom/meters')[0]['devices'][0]['installed_on'];
        // derselbe Tag und ein späterer Tag (Stand vom Tag −10, „früherer“ vom Tag −5)
        foreach ([[$today, $today], [self::day(-10), self::day(-10)], [self::day(-10), self::day(-5)]] as [$mainDate, $prevDate]) {
            $r = $this->post('/api/utility/strom/readings', ['meter_id' => $id, 'date' => $mainDate, 'counter' => 500,
                'previous' => ['date' => $prevDate, 'counter' => 400]]);
            self::assertSame([400, 'errors.reading.previousNotEarlier'], [$r['status'], $r['body']['code'] ?? null], "$prevDate vor $mainDate");
            self::assertStringContainsString($mainDate, (string)($r['body']['error'] ?? ''), 'die Meldung nennt den Tag des Stands');
        }
        // ohne Datum, ohne Stand, kein Objekt
        foreach ([['counter' => 400], ['date' => self::day(-40)], ['date' => self::day(-40), 'counter' => ''], 'gestern'] as $bad) {
            $r = $this->post('/api/utility/strom/readings', ['meter_id' => $id, 'date' => $today, 'counter' => 500, 'previous' => $bad]);
            self::assertSame(400, $r['status'], json_encode($bad));
        }
        // ein ungültiger früherer Stand (Text, Datum außerhalb des Bereichs): wie bei jedem Stand abgelehnt
        foreach ([['date' => self::day(-40), 'counter' => 'abc'], ['date' => '0001-01-01', 'counter' => 300]] as $bad) {
            $r = $this->post('/api/utility/strom/readings', ['meter_id' => $id, 'date' => $today, 'counter' => 500, 'previous' => $bad]);
            self::assertSame(400, $r['status'], json_encode($bad));
        }
        self::assertSame([], (array)$this->json('GET', "/api/utility/strom/readings?meter_id=$id"), 'weder der Stand noch der frühere');
        self::assertSame($installed, $this->json('GET', '/api/utility/strom/meters')[0]['devices'][0]['installed_on'], 'Einbau nicht vorverlegt');
    }

    public function testASecondSendWithTheSameClientRefAddsNoSecondEarlierReading(): void
    {
        $id = $this->newHouse();
        $body = ['meter_id' => $id, 'date' => self::day(0), 'counter' => 2000, 'client_ref' => 'erfassung-0001-abcd',
            'previous' => ['date' => self::day(-200), 'counter' => 1500]];
        self::assertSame(201, $this->post('/api/utility/strom/readings', $body)['status']);
        $again = $this->post('/api/utility/strom/readings', $body);
        self::assertSame(200, $again['status']);
        self::assertTrue($again['body']['data']['duplicate'] ?? false);
        self::assertCount(2, (array)$this->json('GET', "/api/utility/strom/readings?meter_id=$id"));
    }
}
