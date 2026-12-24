<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BackupService;
use Energietracker\Services\IngestService;
use Energietracker\Services\IntervalService;
use Energietracker\Services\ReadingService;
use Energietracker\Support\FieldRules;
use Energietracker\Support\LocalizedException;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.0 (B-12, E22, E24) — Ingest mit `"day": "midnight"`: Der Wert ist der Stand zu Beginn des Tags, dessen
 * Mitternacht ihm am nächsten liegt, nur im Fenster [22:00, 02:00) Ortszeit. Der Push am nächsten an 0 Uhr gewinnt (bei
 * Gleichstand der spätere), unabhängig von der Reihenfolge; die Ablesung trägt die Uhrzeit (`time_of_day`). Ohne das Feld
 * bleibt alles wie bisher. Feste Tage, Zeitzone der Installation.
 */
#[CoversClass(IngestService::class)]
#[CoversClass(ReadingService::class)]
#[CoversClass(FieldRules::class)]
final class IngestMidnightTest extends ServiceTestCase
{
    private IntervalService $iv;
    private IngestService $ingest;
    private string $meterId;
    private string $tz = 'Europe/Berlin';

    protected function setUp(): void
    {
        parent::setUp();
        $this->iv = new IntervalService($this->store, $this->settings);
        $this->ingest = new IngestService($this->meters, $this->readings, $this->i18n, $this->store, $this->iv);
        $this->meterId = $this->setMeterDevices('strom', [[
            'id' => 'd1', 'serial' => null, 'installed_on' => '2025-01-01', 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null,
        ]]);
    }

    /** @return array<string,mixed> Eintrag für den Ingest, Zeitstempel mit dem Offset der Ortszeit (oder `$iso` wörtlich) */
    private function item(string $local, float $value, array $extra = [], ?string $iso = null): array
    {
        $ts = $iso ?? (new \DateTimeImmutable($local, new \DateTimeZone($this->tz)))->format('c');
        return ['utility' => 'strom', 'meter' => $this->meterId, 'value' => $value, 'timestamp' => $ts, 'day' => 'midnight'] + $extra;
    }

    /** @return array<string,mixed> */
    private function push(string $local, float $value, array $extra = [], ?string $iso = null): array
    {
        return $this->ingest->ingest($this->item($local, $value, $extra, $iso));
    }

    /** @return array<string,array<string,mixed>> Ablesungen je Tag */
    private function byDay(): array
    {
        return array_column($this->readings->stored('strom', $this->meterId), null, 'date');
    }

    public function testAPushBeforeMidnightIsTheReadingOfTheDayThatStartsAndDateDoesNotWin(): void
    {
        $r = $this->push('2026-11-30 23:55', 1000.0, ['date' => '2026-11-30']);
        self::assertSame(['created', '2026-12-01', '23:55'], [$r['status'], $r['date'], $r['time_of_day']]);
        $days = $this->byDay();
        self::assertArrayNotHasKey('2026-11-30', $days, 'das mitgeschickte Datum gewinnt nicht');
        self::assertSame([1000.0, '23:55', 'ingest'], [(float)$days['2026-12-01']['counter'], $days['2026-12-01']['time_of_day'], $days['2026-12-01']['source']]);
        $r = $this->push('2026-12-01 00:00', 1000.4, ['date' => '2026-12-01']);
        self::assertSame(['updated', '2026-12-01', '00:00'], [$r['status'], $r['date'], $r['time_of_day']], 'genau Mitternacht gewinnt');
        self::assertSame(1000.4, $this->byDay()['2026-12-01']['counter']);
    }

    /** @return array<string, array{bool}> */
    public static function orders(): array
    {
        return ['zeitlich' => [false], 'umgekehrt' => [true]];
    }

    /**
     * Viertelstunden-Push durch die Nacht (Wallbox 11 kW), in beiden Reihenfolgen: Es gewinnt der Wert um 00:00, die
     * übrigen im Fenster bleiben `kept`, die außerhalb füttern nur die Viertelstunden.
     */
    #[DataProvider('orders')]
    public function testTheQuarterHourClosestToMidnightWinsInAnyOrder(bool $reversed): void
    {
        $items = [];
        $v = 900.0;
        for ($t = new \DateTimeImmutable('2026-11-30 21:30', new \DateTimeZone($this->tz)); $t->format('Y-m-d H:i') <= '2026-12-01 02:30'; $t = $t->modify('+15 minutes')) {
            $items[] = $this->item($t->format('Y-m-d H:i'), $v);
            $v += 2.75;
        }
        self::assertCount(21, $items);
        if ($reversed) $items = array_reverse($items);
        $res = $this->ingest->ingestMany($items);
        $days = $this->byDay();
        self::assertSame(['2026-12-01'], array_keys($days), 'genau ein Stand: der des 01.12.');
        self::assertSame(['00:00', 900.0 + 10 * 2.75], [$days['2026-12-01']['time_of_day'], $days['2026-12-01']['counter']], 'Stand um 00:00');
        self::assertSame(5, $res['outside_window'], '21:30, 21:45, 02:00, 02:15, 02:30');
        self::assertSame(16, $res['created'] + $res['updated'] + $res['kept'], 'im Fenster [22:00, 02:00)');
        self::assertSame(0, $res['failed']);
        $out = array_values(array_filter($res['results'], fn($r) => $r['status'] === 'outside_window'));
        self::assertSame([null, null], [$out[0]['date'], $out[0]['reading_id']], 'außerhalb: keine Ablesung');
    }

    public function testOnATieTheLaterPushWinsWhateverArrivesFirst(): void
    {
        $this->push('2026-12-01 00:05', 1001.0);
        $r = $this->push('2026-11-30 23:55', 1000.0);
        self::assertSame(['kept', '00:05', 1001.0], [$r['status'], $r['time_of_day'], $r['counter']], '23:55 gegen 00:05: der spätere bleibt');
        self::assertSame(1001.0, (float)$this->byDay()['2026-12-01']['counter']);
        self::assertTrue(IngestService::pushWins(5, -5));
        self::assertFalse(IngestService::pushWins(-5, 5));
        self::assertTrue(IngestService::pushWins(0, 0), 'dieselbe Minute: der neue');
        self::assertTrue(IngestService::pushWins(-119 + 1, null), 'ohne Uhrzeit gewinnt der Push');
    }

    /**
     * Drei Pushes um Mitternacht (23:58 2.899,0; 01:30 2.900,0; 01:45 2.900,2), der Stand davor 2.700 am 01.10.2025. Kommt
     * 01:30 zuerst (etwa nach einem Ausfall), ist der Push von 23:58 kein fallender Zähler: Er ist früher gemessen als der Stand,
     * den er ersetzt. Verglichen wird mit dem Stand vor dem Tag. In beiden Reihenfolgen bleibt 2.899,0 um 23:58, ohne Verdacht.
     * Bis dahin galt er als Verdacht, und 01:45 ersetzte ihn (2.900,2, der am weitesten von Mitternacht entfernte).
     */
    #[DataProvider('orders')]
    public function testTheClosestOfThreePushesWinsAndIsNoSuspectInAnyOrder(bool $reversed): void
    {
        $this->setReadings('strom', $this->meterId, [['date' => '2025-10-01', 'counter' => 2700.0, 'device_id' => 'd1']]);
        $a = ['2026-11-14 23:58', 2899.0]; $b = ['2026-11-15 01:30', 2900.0]; $c = ['2026-11-15 01:45', 2900.2];
        $results = [];
        foreach ($reversed ? [$b, $a, $c] : [$a, $b, $c] as [$t, $v]) $results[$t] = $this->push($t, $v);
        $day = $this->byDay()['2026-11-15'] ?? null;
        self::assertNotNull($day);
        self::assertSame([2899.0, '23:58', false], [(float)$day['counter'], $day['time_of_day'], !empty($day['is_suspect'])], 'Stand des 15.11.');
        foreach ($results as $t => $r) self::assertFalse((bool)$r['suspect'], "$t: kein Verdacht");
        self::assertSame('kept', $results['2026-11-15 01:45']['status']);
    }

    public function testOutsideTheWindowOnlyTheQuarterHoursCount(): void
    {
        $this->setReadings('strom', $this->meterId, [['date' => '2026-12-01', 'counter' => 1000.0, 'device_id' => 'd1']]);
        $this->push('2026-12-01 13:45', 1004.0);
        $r = $this->push('2026-12-01 14:00', 1005.0);
        self::assertSame(['outside_window', null, false], [$r['status'], $r['date'], $r['suspect']]);
        self::assertSame(1, $r['intervals'], 'eine Viertelstunde verteilt');
        self::assertSame([1000.0], array_map('floatval', array_column($this->readings->stored('strom', $this->meterId), 'counter')), 'die Ablesung bleibt, kein neuer Tag');
        self::assertSame(1005.0, $this->iv->sample('strom', $this->meterId)['counter'], 'Stützwert der Viertelstunden');
        // ein fallender Wert außerhalb ist weiter ein Verdacht und füttert nichts
        $r = $this->push('2026-12-01 14:15', 990.0);
        self::assertSame(['outside_window', true], [$r['status'], $r['suspect']]);
        self::assertArrayNotHasKey('intervals', $r);
    }

    public function testWithoutATimestampOrWithAnotherValueTheFieldIsRefused(): void
    {
        foreach ([[['day' => 'midnight'], 'errors.ingest.dayNeedsTimestamp'], [['day' => 'noon', 'timestamp' => '2026-12-01T00:00:00+01:00'], 'errors.common.valueInvalid']] as [$in, $code]) {
            try {
                $this->ingest->ingest(['utility' => 'strom', 'meter' => $this->meterId, 'value' => 1.0] + $in);
                self::fail("$code erwartet");
            } catch (LocalizedException $e) {
                self::assertSame($code, $e->key);
            }
        }
        self::assertSame([], $this->readings->stored('strom', $this->meterId), 'nichts gespeichert');
    }

    public function testWithoutTheFieldEverythingStaysAsBefore(): void
    {
        $ts = (new \DateTimeImmutable('2026-11-30 23:55', new \DateTimeZone($this->tz)))->format('c');
        $r = $this->ingest->ingest(['utility' => 'strom', 'meter' => $this->meterId, 'value' => 1000.0, 'timestamp' => $ts, 'date' => '2026-11-30']);
        self::assertSame(['created', '2026-11-30'], [$r['status'], $r['date']], 'date gewinnt wie bisher');
        self::assertArrayNotHasKey('time_of_day', $r);
        self::assertArrayNotHasKey('time_of_day', $this->byDay()['2026-11-30'], 'ohne `day` keine Uhrzeit');
        // ein alter Push mit anderem Stand nimmt die Uhrzeit eines Pushs um Mitternacht weg
        $this->push('2026-12-01 00:00', 1001.0);
        self::assertSame('00:00', $this->byDay()['2026-12-01']['time_of_day']);
        $this->ingest->ingest(['utility' => 'strom', 'meter' => $this->meterId, 'value' => 1007.0, 'date' => '2026-12-01']);
        self::assertArrayNotHasKey('time_of_day', $this->byDay()['2026-12-01'], 'der Wert ist nicht mehr der um 00:00');
    }

    public function testAReadingWithoutTimeOfDayYieldsToThePush(): void
    {
        $this->setReadings('strom', $this->meterId, [['date' => '2026-12-01', 'counter' => 990.0, 'device_id' => 'd1']]);
        $r = $this->push('2026-12-01 01:30', 1000.0);
        self::assertSame(['updated', '01:30'], [$r['status'], $r['time_of_day']], 'von Hand oder aus einer Datei: der Push ersetzt wie beim Upsert je Tag');
    }

    /**
     * Zeitumstellung: Am 25.10.2026 kommt 02:00–02:59 zweimal, am 29.03.2026 gar nicht. Gezählt wird auf der Uhr, das Fenster
     * ist halboffen.
     *
     * @return array<string, array{string, string, ?string, ?string}>
     */
    public static function clockChanges(): array
    {
        return [
            'Herbst 02:30 Sommerzeit'  => ['Europe/Berlin', '2026-10-25T02:30:00+02:00', null, null],
            'Herbst 02:30 Winterzeit'  => ['Europe/Berlin', '2026-10-25T02:30:00+01:00', null, null],
            'Herbst 01:30'             => ['Europe/Berlin', '2026-10-25T01:30:00+02:00', '2026-10-25', '01:30'],
            'Frühjahr 01:59'           => ['Europe/Berlin', '2026-03-29T01:59:00+01:00', '2026-03-29', '01:59'],
            'Frühjahr 03:00'           => ['Europe/Berlin', '2026-03-29T03:00:00+02:00', null, null],
            'Frühjahr 22:00 am Vortag' => ['Europe/Berlin', '2026-03-28T22:00:00+01:00', '2026-03-29', '22:00'],
            'London 01:30 Sommerzeit'  => ['Europe/London', '2026-10-25T01:30:00+01:00', '2026-10-25', '01:30'],
            'London 01:30 Winterzeit'  => ['Europe/London', '2026-10-25T01:30:00+00:00', '2026-10-25', '01:30'],
            'UTC-Stempel'              => ['Europe/Berlin', '2026-11-30T23:00:00Z', '2026-12-01', '00:00'],
        ];
    }

    #[DataProvider('clockChanges')]
    public function testTheWindowOnClockChangeDays(string $tz, string $iso, ?string $day, ?string $time): void
    {
        $w = IngestService::midnightWindow(new \DateTimeImmutable($iso), new \DateTimeZone($tz));
        self::assertSame([$day, $time], [$w['date'] ?? null, $w['time'] ?? null]);
    }

    /**
     * Europe/London, 25.10.2026: 01:30 kommt zweimal vor (Sommer- und Winterzeit). Die Uhrzeit `HH:MM` trennt beide nicht; dann
     * gilt „dieselbe Minute, der neue“. Beide liegen 90 Minuten nach Mitternacht; 00:30 schlägt beide.
     */
    public function testTheDoubledHourInLondonCountsOnTheClock(): void
    {
        $this->settings->set(['timezone' => 'Europe/London']);
        $this->iv = new IntervalService($this->store, $this->settings);
        $this->ingest = new IngestService($this->meters, $this->readings, $this->i18n, $this->store, $this->iv);
        $this->tz = 'Europe/London';
        $this->push('', 1000.0, [], '2026-10-25T01:30:00+01:00');
        $r = $this->push('', 1001.0, [], '2026-10-25T01:30:00+00:00');
        self::assertSame(['updated', '01:30'], [$r['status'], $r['time_of_day']]);
        $r = $this->push('', 999.5, [], '2026-10-25T00:30:00+01:00');
        self::assertSame(['updated', '00:30'], [$r['status'], $r['time_of_day']], 'näher an Mitternacht');
    }

    /**
     * Vor Mitternacht angelegt, liegt der Tag des Stands noch in der Zukunft (`is_future`). Ist der Tag erreicht, nimmt der
     * nächste Push desselben Zählers den Merker zurück: Sonst bliebe der Stand ausgeschlossen, wenn nach Mitternacht kein
     * näherer Push kommt (Ausfall, täglicher Push um 23:55). Ein von Hand vorgemerkter Stand bleibt vorgemerkt.
     */
    public function testAPlannedMidnightReadingCountsOnceItsDayHasCome(): void
    {
        $this->setReadings('strom', $this->meterId, [
            ['date' => '2026-12-01', 'counter' => 1000.0, 'device_id' => 'd1', 'is_future' => true, 'source' => 'ingest', 'time_of_day' => '23:55'],
            ['date' => '2026-12-05', 'counter' => 1100.0, 'device_id' => 'd1', 'is_future' => true],
        ]);
        self::assertSame(0, $this->readings->settleMidnight('strom', $this->meterId, '2026-11-30'), 'am 30.11. noch nicht');
        self::assertSame(1, $this->readings->settleMidnight('strom', $this->meterId, '2026-12-01'));
        $days = $this->byDay();
        self::assertFalse($days['2026-12-01']['is_future']);
        self::assertTrue($days['2026-12-05']['is_future'], 'von Hand vorgemerkt: bleibt');
        self::assertSame(0, $this->readings->settleMidnight('strom', $this->meterId, '2026-12-06'), 'auch nach seinem Tag');
        self::assertTrue($this->byDay()['2026-12-05']['is_future'], 'von Hand vorgemerkt: bleibt nach seinem Tag (E27)');
        // über den Ingest: ein beliebiger Push desselben Zählers (Tage in der Vergangenheit)
        $this->setReadings('strom', $this->meterId, [
            ['date' => '2026-12-01', 'counter' => 1000.0, 'device_id' => 'd1', 'is_future' => true, 'source' => 'ingest', 'time_of_day' => '23:55']]);
        $this->push('2026-12-01 14:00', 1003.0);
        self::assertFalse($this->byDay()['2026-12-01']['is_future']);
    }

    public function testTimeOfDayTravelsThroughTheBackupAndBreaksNoRule(): void
    {
        $this->push('2026-11-30 23:55', 1000.0);
        $backup = new BackupService($this->store, $this->i18n);
        $export = $backup->export(false);
        $this->setReadings('strom', $this->meterId, []);
        $backup->import($export, false, true);
        self::assertSame('23:55', $this->byDay()['2026-12-01']['time_of_day'], 'Rundreise');
        self::assertSame([], FieldRules::problems(['meter_id' => 'm', 'date' => '2026-12-01', 'counter' => 1.0, 'time_of_day' => '00:00'], 'readings'));
        foreach (['24:00', '7:05', '23:60', 'abends', 2355] as $bad) {
            self::assertSame(['time:time_of_day'], FieldRules::problems(['meter_id' => 'm', 'date' => '2026-12-01', 'counter' => 1.0, 'time_of_day' => $bad], 'readings'), (string)$bad);
        }
        // eine Sicherung mit unlesbarer Uhrzeit: Bestand liest sie als nicht eingetragen (dann gewinnt der nächste Push)
        $row = FieldRules::usable(['meter_id' => 'm', 'date' => '2026-12-01', 'counter' => 1.0, 'time_of_day' => '25:00'], 'readings');
        self::assertNull($row['time_of_day']);
        self::assertNull(IngestService::storedOffset($row));
    }

    /**
     * Beispielhaushalt geladen: Der zurückgestellte Stand behält `day`, damit er beim Einspielen wieder nach der
     * Mitternacht zählt; sein Tag ist der aus dem Zeitstempel (nicht das mitgeschickte `date`).
     */
    public function testAHeldPushKeepsTheMidnightRule(): void
    {
        $hold = new \Energietracker\Services\IngestHold($this->store);
        $this->ingest->attachHold($hold);
        $s = (array)$this->store->read('settings.json', []);
        $s[\Energietracker\Services\DemoService::MARKER] = ['persona' => \Energietracker\Services\SettingsService::PERSONAS[0], 'loaded_at' => '2026-11-30T12:00:00+01:00'];
        $this->store->write('settings.json', $s);
        self::assertTrue($hold->active(), 'Beispielhaushalt geladen');
        $r = $this->push('2026-11-30 23:55', 1000.0, ['date' => '2026-11-30']);
        self::assertSame(['held', '2026-12-01'], [$r['status'], $r['date']]);
        $held = $hold->all()[0]['input'];
        self::assertSame(['midnight', '2026-12-01'], [$held['day'] ?? null, $held['date']]);
        // eingespielt wie jeder Push: Stand des 01.12. mit Uhrzeit
        $hold->clear();
        $s[\Energietracker\Services\DemoService::MARKER] = null;
        $this->store->write('settings.json', $s);
        $res = $this->ingest->ingestMany([$held]);
        self::assertSame(['created', '2026-12-01', '23:55'], [$res['results'][0]['status'], $res['results'][0]['date'], $res['results'][0]['time_of_day']]);
    }

    /** Die Referenz (DE/EN, `doc-claim: ingest-midnight`) nennt Feld, Fenster, Status und Codes, die der Code hat. */
    public function testTheApiReferenceStatesTheRule(): void
    {
        $root = dirname(__DIR__, 3);
        $fmt = fn(int $m) => sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
        foreach (['docs/referenz/api.md', 'docs/en/referenz/api.md'] as $rel) {
            $doc = (string)file_get_contents("$root/$rel");
            self::assertSame(1, preg_match('/<!-- doc-claim: ingest-midnight -->(.*?)<!-- \/doc-claim -->/s', $doc, $m), $rel);
            foreach (['`timestamp`', '`date`', $fmt(IngestService::WINDOW_FROM), $fmt(IngestService::WINDOW_TO), '01:59', '**`kept`**', '**`outside_window`**',
                      '`errors.ingest.dayNeedsTimestamp`', '`errors.common.valueInvalid`', '`"midnight"`', '`time_of_day`', '`is_future`'] as $w) {
                self::assertStringContainsString($w, $m[1], "$rel: $w");
            }
        }
        self::assertSame('midnight', IngestService::DAY_MIDNIGHT);
    }

    public function testTheReadingApiSetsAndDropsTheTime(): void
    {
        $r = $this->readings->create('strom', ['meter_id' => $this->meterId, 'date' => '2026-12-01', 'counter' => 1000.0, 'time_of_day' => '00:05']);
        self::assertSame('00:05', $r['time_of_day']);
        self::assertSame('00:05', $this->readings->update('strom', $r['id'], ['note' => 'Notiz'])['time_of_day'], 'Notiz allein: bleibt');
        self::assertArrayNotHasKey('time_of_day', $this->readings->update('strom', $r['id'], ['counter' => 1001.0]), 'anderer Stand: weg');
        try {
            $this->readings->update('strom', $r['id'], ['time_of_day' => '25:00']);
            self::fail('400 erwartet');
        } catch (LocalizedException $e) {
            self::assertSame(['errors.common.valueInvalid', 'time_of_day'], [$e->key, $e->params['field']]);
        }
        // CSV/Umzug: ein anderer Stand am Tag nimmt die Uhrzeit weg
        $this->readings->update('strom', $r['id'], ['time_of_day' => '00:05']);
        $this->readings->upsertMany('strom', $this->meterId, [['date' => '2026-12-01', 'counter' => 1002.0]]);
        self::assertArrayNotHasKey('time_of_day', $this->byDay()['2026-12-01']);
    }
}
