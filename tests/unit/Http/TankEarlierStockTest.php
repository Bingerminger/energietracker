<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Http\HttpStatusException;
use Energietracker\Services\HouseholdService;
use Energietracker\Support\LocalizedException;
use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.14.0 (Tor) — Tanks: „Bestand an einem früheren Tag“ im Assistenten (`POST /api/household/setup`, additiv
 * `tanks.<art>.earlier {date, stock}`). Gespeichert über die vorhandenen Felder: Start des Tanks (Einbau) = dieser Tag,
 * Anfangsbestand = dieser Bestand, der heutige Bestand als Peilstand von heute (`tank_levels`). Lieferungen zwischen beiden
 * Tagen zählen als Lieferung. So gibt es am ersten Tag einen Verbrauch. Ohne das Feld bleibt alles wie bisher: Start heute,
 * keine Rate (`no_calibration`), Verbrauch 0.
 *
 * Die Erwartungen kommen aus der Handrechnung (Bestand damals + Lieferung − Bestand heute), nicht aus der App. Erfundene
 * Werte.
 */
#[CoversNothing]
final class TankEarlierStockTest extends HttpServerTestCase
{
    protected bool $defaultMeters = false;

    /** @return array{status:int, data:mixed, code:?string, detail:mixed, error:?string} */
    private function call(string $method, string $path, mixed $payload = null): array
    {
        $r = $this->request($method, $path, ['Content-Type: application/json', "Origin: {$this->base}", 'X-ET-Language: de'],
            $payload === null ? null : (string)json_encode($payload));
        $j = json_decode($r['body'], true);
        return ['status' => $r['status'], 'data' => $j['data'] ?? null, 'code' => $j['code'] ?? null, 'detail' => $j['detail'] ?? null,
            'error' => $j['error'] ?? null];
    }

    private function newHouse(): string
    {
        $this->startServer(['language' => 'de'], ['ET_WEATHER' => 'off']);
        // der Tag des Servers (Zeitzone der Installation), mit dem er den Peilstand von heute datiert
        return (string)$this->json('GET', '/api/settings')['household_state']['today'];
    }

    private static function shift(string $day, int $days): string
    {
        return (new \DateTimeImmutable($day))->modify("$days days")->format('Y-m-d');
    }

    /** @return array<string,mixed> der einzige Tank der Art */
    private function tank(string $u): array
    {
        $m = (array)$this->json('GET', "/api/utility/$u/meters");
        self::assertCount(1, $m, "$u: ein Tank");
        return (array)$m[0];
    }

    /**
     * Verbrauch aus dem Tankbuch: Summe der Tage vor heute (zwischen dem Start und dem Peilstand von heute, der den Bestand
     * zu Beginn des Tages nennt; den Verbrauch des heutigen Tags schätzt die Rate), Rate, Stützstellen, alle Tage.
     */
    private function book(string $u, string $id, string $today): array
    {
        $h = (array)$this->json('GET', "/api/utility/$u/meters/$id/stock-history");
        $days = (array)($h['days'] ?? []);
        $before = array_sum(array_map(fn(array $d): float => $d['date'] < $today ? (float)$d['consumption'] : 0.0, $days));
        $all = array_sum(array_map(fn(array $d): float => (float)$d['consumption'], $days));
        $anchors = array_map(fn(array $a): array => [$a['date'], $a['kind'], (float)$a['stock']], (array)($h['anchors'] ?? []));
        return ['calibration' => $h['calibration'] ?? null, 'before' => $before, 'all' => $all, 'anchors' => $anchors,
            'warnings' => array_column((array)($h['warnings'] ?? []), 'code'), 'first' => $days[0] ?? null];
    }

    public function testHeatingOilWithAnEarlierStockHasConsumptionOnTheFirstDay(): void
    {
        $today = $this->newHouse();
        $earlier = self::shift($today, -60);
        $r = $this->call('POST', '/api/household/setup', ['utilities' => ['strom', 'heizoel'],
            'tanks' => ['heizoel' => ['capacity' => 3000, 'initial' => 1500, 'earlier' => ['date' => $earlier, 'stock' => '2000']]]]);
        self::assertSame(200, $r['status'], (string)json_encode($r));
        $t = $this->tank('heizoel');
        // gespeichert über die vorhandenen Felder
        self::assertSame($earlier, $t['devices'][0]['installed_on'] ?? null, 'Start des Tanks = der frühere Tag');
        self::assertEquals(2000.0, $t['initial_stock'], 'Anfangsbestand = der Bestand damals');
        self::assertEquals(3000.0, $t['capacity']);
        self::assertSame([['date' => $today, 'level' => 1500.0]], array_map(fn(array $l): array => ['date' => $l['date'], 'level' => (float)$l['level']],
            (array)($t['tank_levels'] ?? [])), 'der heutige Bestand als Peilstand von heute');
        // die Lieferung dazwischen zählt
        $d = $this->call('POST', '/api/utility/heizoel/deliveries', ['meter_id' => $t['id'], 'date' => self::shift($today, -30), 'quantity' => 500, 'total_eur' => 550]);
        self::assertSame(201, $d['status'], (string)json_encode($d));
        $b = $this->book('heizoel', (string)$t['id'], $today);
        // Handrechnung: 2000 + 500 − 1500 = 1000 L, gemessen zwischen dem früheren Tag und heute
        self::assertSame('anchors', $b['calibration'], 'eine Rate aus den bekannten Beständen');
        self::assertEqualsWithDelta(1000.0, $b['before'], 0.5, 'Verbrauch 2000 + 500 − 1500');
        self::assertSame([[$earlier, 'start', 2000.0], [$today, 'level', 1500.0]], $b['anchors'], 'Start damals, Peilstand heute');
        self::assertSame($earlier, $b['first']['date'] ?? null, 'das Tankbuch beginnt am früheren Tag');
        self::assertGreaterThan(0.0, $b['all'] - $b['before'], 'heute schätzt die Rate weiter');
        self::assertNotContains('no_calibration', $b['warnings']);
    }

    public function testPelletsWithAnEarlierStockLikewiseInKilograms(): void
    {
        $today = $this->newHouse();
        $earlier = self::shift($today, -50);
        $r = $this->call('POST', '/api/household/setup', ['utilities' => ['pellets'],
            'tanks' => ['pellets' => ['capacity' => '6000', 'initial' => '4100', 'earlier' => ['date' => $earlier, 'stock' => '3200']]]]);
        self::assertSame(200, $r['status'], (string)json_encode($r));
        $t = $this->tank('pellets');
        self::assertSame('kg', $t['capacity_unit'] ?? null);
        self::assertSame($earlier, $t['devices'][0]['installed_on'] ?? null);
        $d = $this->call('POST', '/api/utility/pellets/deliveries', ['meter_id' => $t['id'], 'date' => self::shift($today, -20), 'quantity' => 2000, 'total_eur' => 700]);
        self::assertSame(201, $d['status'], (string)json_encode($d));
        $b = $this->book('pellets', (string)$t['id'], $today);
        // Handrechnung: 3200 + 2000 − 4100 = 1100 kg
        self::assertSame('anchors', $b['calibration']);
        self::assertEqualsWithDelta(1100.0, $b['before'], 0.5);
        self::assertSame([[$earlier, 'start', 3200.0], [$today, 'level', 4100.0]], $b['anchors']);
    }

    public function testWithoutTheFieldEverythingStaysAsBefore(): void
    {
        $today = $this->newHouse();
        $r = $this->call('POST', '/api/household/setup', ['utilities' => ['heizoel'], 'tanks' => ['heizoel' => ['capacity' => 3000, 'initial' => 1500]]]);
        self::assertSame(200, $r['status']);
        $t = $this->tank('heizoel');
        self::assertSame($today, $t['devices'][0]['installed_on'] ?? null, 'Start heute');
        self::assertEquals(1500.0, $t['initial_stock']);
        self::assertSame([], (array)($t['tank_levels'] ?? []), 'kein Peilstand');
        // die letzte Lieferung liegt vor dem Start und steckt im Anfangsbestand
        $this->call('POST', '/api/utility/heizoel/deliveries', ['meter_id' => $t['id'], 'date' => self::shift($today, -30), 'quantity' => 500, 'total_eur' => 550]);
        $b = $this->book('heizoel', (string)$t['id'], $today);
        self::assertSame('none', $b['calibration'], 'keine Rate');
        self::assertContains('no_calibration', $b['warnings']);
        self::assertEqualsWithDelta(0.0, $b['all'], 0.001, 'Verbrauch 0');
        // leer geschickt heißt ebenso „ohne“ (beide Felder leer, wie aus dem Assistenten)
        $this->newHouse();
        $r2 = $this->call('POST', '/api/household/setup', ['utilities' => ['heizoel'], 'tanks' => ['heizoel' => ['capacity' => 3000, 'initial' => 1500,
            'earlier' => ['date' => '', 'stock' => '']]]]);
        self::assertSame(200, $r2['status']);
        self::assertSame([], (array)($this->tank('heizoel')['tank_levels'] ?? []));
    }

    public function testTheChecksAnswer422WithTheirKeyAndWriteNothing(): void
    {
        $today = $this->newHouse();
        $tank = fn(array $earlier, array $more = []): array => ['utilities' => ['strom', 'heizoel'],
            'tanks' => ['heizoel' => ['capacity' => 3000, 'initial' => 1500, 'earlier' => $earlier] + $more]];
        $cases = [
            'Tag in der Zukunft' => [$tank(['date' => self::shift($today, 2), 'stock' => 2000]), 'errors.household.earlierNotBeforeToday', 'earlier_not_before'],
            'Bestand über der Tankgröße' => [$tank(['date' => self::shift($today, -60), 'stock' => 3100]), 'errors.household.earlierAboveCapacity', 'earlier_above'],
            'nur das Datum' => [$tank(['date' => self::shift($today, -60), 'stock' => '']), 'errors.household.earlierIncomplete', 'earlierStock'],
            'nur der Bestand' => [$tank(['date' => '', 'stock' => 2000]), 'errors.household.earlierIncomplete', 'earlierDate'],
            'Bestand kein Wert' => [$tank(['date' => self::shift($today, -60), 'stock' => 'viel']), 'errors.household.earlierIncomplete', 'earlierStock'],
            'Bestand negativ' => [$tank(['date' => self::shift($today, -60), 'stock' => -5]), 'errors.household.earlierIncomplete', 'earlierStock'],
        ];
        foreach ($cases as $name => [$payload, $key, $code]) {
            $r = $this->call('POST', '/api/household/setup', $payload);
            self::assertSame([422, $key], [$r['status'], $r['code']], "$name: " . json_encode($r));
            self::assertSame(['heizoel' => $code], $r['detail']['earlier'] ?? null, "$name: Feld für den Assistenten");
            self::assertStringContainsString('Heizöl', (string)$r['error'], "$name: die Meldung nennt die Art");
            self::assertSame([], (array)$this->json('GET', '/api/utility/heizoel/meters'), "$name: kein Tank");
            self::assertSame([], (array)$this->json('GET', '/api/utility/strom/meters'), "$name: alles oder nichts, auch kein Stromzähler");
        }
        // Datum wie bei Ständen: unlesbar oder vor 1900 → die Regel jedes Datums (400)
        foreach (['gestern' => 'errors.common.dateInvalid', '1899-12-31' => 'errors.common.dateOutOfRange'] as $date => $key) {
            $r = $this->call('POST', '/api/household/setup', $tank(['date' => $date, 'stock' => 2000]));
            self::assertSame([400, $key], [$r['status'], $r['code']], "$date: " . json_encode($r));
        }
        // ein früherer Bestand ohne Größe und heutigen Bestand: kein Tank „für später“, sondern die fehlenden Angaben (400)
        $r = $this->call('POST', '/api/household/setup', ['utilities' => ['heizoel'], 'tanks' => ['heizoel' => ['earlier' => ['date' => self::shift($today, -60), 'stock' => 2000]]]]);
        self::assertSame([400, 'errors.household.tankDetails'], [$r['status'], $r['code']]);
        self::assertSame(['heizoel' => ['capacity', 'initial']], $r['detail']['missing'] ?? null);
        self::assertSame(400, $this->call('POST', '/api/household/setup', $tank(['nein']))['status'], 'eine Liste statt eines Objekts');
    }

    /** Die Grenze am Tag selbst, mit festem Tag (unabhängig von der Uhr): heute nein, gestern ja, 1900 ja. */
    public function testTheDayMustBeBeforeTodayWithAFixedToday(): void
    {
        $today = '2026-12-04';
        $ok = HouseholdService::earlierOf(['date' => '2026-12-03', 'stock' => '1234,5'], 3000.0, $today, 'heizoel', 'Heizöl');
        self::assertSame(['date' => '2026-12-03', 'stock' => 1234.5], $ok);
        self::assertSame(['date' => '1900-01-01', 'stock' => 0.0], HouseholdService::earlierOf(['date' => '1900-01-01', 'stock' => 0], 3000.0, $today, 'heizoel', 'Heizöl'));
        self::assertNull(HouseholdService::earlierOf(null, 3000.0, $today, 'heizoel', 'Heizöl'));
        self::assertNull(HouseholdService::earlierOf(['date' => ' ', 'stock' => null], 3000.0, $today, 'heizoel', 'Heizöl'));
        self::assertSame(3060.0, HouseholdService::earlierOf(['date' => '2026-11-01', 'stock' => 3060], 3000.0, $today, 'heizoel', 'Heizöl')['stock'],
            '2 % über der Größe gelten als Ablesegenauigkeit (wie beim Anfangsbestand)');
        foreach (['2026-12-04' => 'heute', '2026-12-05' => 'morgen'] as $day => $name) {
            try {
                HouseholdService::earlierOf(['date' => $day, 'stock' => 100], 3000.0, $today, 'heizoel', 'Heizöl');
                self::fail("$name: angenommen");
            } catch (HttpStatusException $e) {
                self::assertSame([422, 'errors.household.earlierNotBeforeToday', ['earlier' => ['heizoel' => 'earlier_not_before']]], [$e->status, $e->key, $e->detail], $name);
            }
        }
        try {
            HouseholdService::earlierOf(['date' => '0150-01-01', 'stock' => 100], 3000.0, $today, 'heizoel', 'Heizöl');
            self::fail('Jahr 0150 angenommen');
        } catch (LocalizedException $e) {
            self::assertSame('errors.common.dateOutOfRange', $e->key);
        }
    }
}
