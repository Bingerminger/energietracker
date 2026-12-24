<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ActivityService;
use Energietracker\Services\AgendaService;
use Energietracker\Services\AttachmentService;
use Energietracker\Services\BackupService;
use Energietracker\Services\BenchmarkService;
use Energietracker\Services\DeliveryService;
use Energietracker\Services\IngestService;
use Energietracker\Services\ReadingService;
use Energietracker\Services\RecommendationService;
use Energietracker\Services\ReminderService;
use Energietracker\Services\StandingReadingService;
use Energietracker\Support\FieldRules;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.0 (#113) — Ein Stand aus Home Assistant, den eine Person bearbeitet hat, ist ihr Stand: Stand oder Notiz geändert
 * (Merker `edited`) oder „Stand ist richtig“ (`is_verified`). „Stehende Stände entfernen“ lässt ihn stehen. Ist der
 * letzte Stand vor dem Sprung bestätigt, gibt es keine Lücke (bestätigter Stillstand), und „Stand steht“ meldet ihn nicht;
 * eine geänderte Notiz allein beendet die Lücke nicht. Die Herkunft bleibt `ingest`. Alle Stände kommen durch den echten
 * Ingest, bearbeitet wird über ReadingService::update wie im Dialog.
 */
#[CoversClass(ReadingService::class)]
#[CoversClass(StandingReadingService::class)]
final class StandingReadingsEditedTest extends ServiceTestCase
{
    private AgendaService $agenda;
    private ActivityService $activity;
    private StandingReadingService $standing;
    private IngestService $ingest;
    private string $meterId;

    protected function setUp(): void
    {
        parent::setUp();
        $reminders = new ReminderService($this->store, $this->settings, $this->i18n);
        $recs = new RecommendationService($this->store, $this->meters, $this->consumption, $this->settings,
            new BenchmarkService($this->consumption, $this->meters, $this->settings, $this->i18n),
            new DeliveryService($this->store, $this->meters, $this->i18n), $this->i18n);
        $this->agenda = new AgendaService($this->settings, $this->meters, $this->readings, $this->contracts,
            $this->consumption, $reminders, $recs, $this->i18n);
        $this->activity = new ActivityService($this->store, $this->settings, $this->i18n, fn(): ?array => null);
        foreach ([$this->readings, $reminders, $recs, $this->agenda] as $svc) $svc->attachActivity($this->activity);
        $this->activity->attach($reminders, $this->contracts, $recs);
        $this->standing = new StandingReadingService($this->store, $this->settings, $this->meters, $this->readings, $this->i18n, $this->activity);
        $this->ingest = new IngestService($this->meters, $this->readings, $this->i18n);
        $this->meterId = $this->setMeterDevices('strom', [[
            'id' => 'd1', 'serial' => null, 'installed_on' => '2025-01-01', 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null,
        ]]);
    }

    /** Ein Push aus Home Assistant für einen Tag. @return array<string,mixed> */
    private function push(string $date, float $value): array
    {
        return $this->ingest->ingest(['utility' => 'strom', 'meter' => $this->meterId, 'value' => $value, 'date' => $date]);
    }

    /**
     * Strom täglich aus Home Assistant: bis zum 05.03.2026 (1.033,4) zählt er, vom 06. bis 09.03. steht er, am 10.03.
     * zählt er wieder (1.072,6). Abweichende Werte je Tag in `$other`.
     *
     * @param array<string,float> $other
     */
    private function pushDays(array $other = []): void
    {
        $days = ['2026-03-01' => 1000.0, '2026-03-02' => 1008.2, '2026-03-03' => 1016.9, '2026-03-04' => 1025.0, '2026-03-05' => 1033.4,
                 '2026-03-06' => 1033.4, '2026-03-07' => 1033.4, '2026-03-08' => 1033.4, '2026-03-09' => 1033.4, '2026-03-10' => 1072.6];
        foreach (array_replace($days, $other) as $d => $v) $this->push($d, $v);
    }

    /** @return array<string,array<string,mixed>> gespeicherte Ablesungen je Tag */
    private function byDay(): array
    {
        return array_column($this->readings->stored('strom', $this->meterId), null, 'date');
    }

    private function id(string $date): string
    {
        return (string)$this->byDay()[$date]['id'];
    }

    /** @return list<string> Tage, die „Stehende Stände entfernen“ löschen würde (alle Lücken) */
    private function listed(): array
    {
        $out = [];
        foreach ($this->standing->gaps('strom', $this->meterId, '2026-03-20')['gaps'] as $g) {
            foreach ($g['readings'] as $r) $out[] = $r['date'];
        }
        return $out;
    }

    /** Der Mischfall: Push, dann bearbeitet. Was die Person angefasst hat, bleibt; der Rest der Lücke geht. */
    public function testPushThenEditedStaysAndTheRestGoes(): void
    {
        $this->pushDays();
        self::assertSame(['2026-03-06', '2026-03-07', '2026-03-08', '2026-03-09'], $this->listed(), 'Ausgangslage: alle stehenden Stände');
        // Notiz geändert (wie der Dialog: Stand und Notiz kommen immer mit)
        $this->readings->update('strom', $this->id('2026-03-07'), ['counter' => 1033.4, 'note' => 'Sensor neu gestartet']);
        // „Stand ist richtig“
        $this->readings->update('strom', $this->id('2026-03-08'), ['is_verified' => true]);
        $days = $this->byDay();
        self::assertSame([true, 'ingest'], [$days['2026-03-07']['edited'] ?? null, $days['2026-03-07']['source'] ?? null], 'Merker, die Herkunft bleibt');
        self::assertArrayNotHasKey('edited', $days['2026-03-08'], 'bestätigt: kein Merker, gelesen wird is_verified');
        self::assertSame(['2026-03-06', '2026-03-09'], $this->listed());
        $g = $this->standing->gaps('strom', $this->meterId, '2026-03-20')['gaps'][0];
        self::assertSame(['2026-03-05', '2026-03-10'], [$g['changed_on'], $g['resumed_on']], 'die Lücke bleibt dieselbe');
        self::assertSame([['note' => 'Home Assistant', 'is_verified' => false], ['note' => 'Home Assistant', 'is_verified' => false]],
            array_map(fn($r) => ['note' => $r['note'], 'is_verified' => $r['is_verified']], $g['readings']), 'Notiz und Bestätigung für den Dialog');

        $res = $this->standing->remove('strom', $this->meterId, ['changed_on' => '2026-03-05', 'ids' => array_column($g['readings'], 'id')]);
        self::assertSame(2, $res['removed']);
        $left = array_keys($this->byDay());
        self::assertContains('2026-03-07', $left, 'bearbeitet: bleibt');
        self::assertContains('2026-03-08', $left, 'bestätigt: bleibt');
        self::assertNotContains('2026-03-06', $left);
        self::assertNotContains('2026-03-09', $left);
        self::assertSame([], $this->listed(), 'danach keine Lücke mehr zu entfernen');
    }

    /**
     * Ein falscher Wert aus Home Assistant, von der Person auf den stehenden Stand korrigiert: ohne Merker stünde er in
     * der Liste (derselbe Stand wie die Lücke), mit Merker bleibt er.
     */
    public function testAValueCorrectedToTheStandingOneStays(): void
    {
        $this->pushDays(['2026-03-07' => 0.0]);
        self::assertTrue($this->byDay()['2026-03-07']['is_suspect'] ?? false, 'Ausgangslage: fallender Wert, Verdacht');
        $this->readings->update('strom', $this->id('2026-03-07'), ['counter' => 1033.4, 'note' => 'Home Assistant']);
        $r = $this->byDay()['2026-03-07'];
        self::assertSame([true, 1033.4], [$r['edited'] ?? null, (float)$r['counter']]);
        self::assertArrayNotHasKey('is_suspect', $r, 'der korrigierte Stand ist geklärt');
        self::assertSame(['2026-03-06', '2026-03-08', '2026-03-09'], $this->listed());
    }

    /**
     * Nur der Wert geändert (kein Verdacht, den die Korrektur mit aufhebt): ein zu hoher Wert aus Home Assistant am 07.03.,
     * von der Person auf den stehenden Stand gesetzt. Der 08. und 09.03. fielen beim Push unter 1.040 und bleiben Verdacht.
     */
    public function testAChangedValueAloneKeepsTheReading(): void
    {
        $this->pushDays(['2026-03-07' => 1040.0]);
        $days = $this->byDay();
        self::assertSame([false, true, true], [$days['2026-03-07']['is_suspect'] ?? false, $days['2026-03-08']['is_suspect'] ?? false,
            $days['2026-03-09']['is_suspect'] ?? false], 'Ausgangslage');
        $this->readings->update('strom', $this->id('2026-03-07'), ['counter' => 1033.4]);
        self::assertTrue($this->byDay()['2026-03-07']['edited'] ?? null);
        self::assertSame(['2026-03-06'], $this->listed(), 'ohne Merker stünde der 07.03. dabei');
    }

    /** Der letzte Stand vor dem Sprung bestätigt: echter Stillstand, keine Lücke; Rückgängig bringt sie zurück. */
    public function testConfirmingTheLastStandingReadingIsARealStandstill(): void
    {
        $this->pushDays();
        $id = $this->id('2026-03-09');
        $this->readings->update('strom', $id, ['is_verified' => true]);
        self::assertSame([], $this->listed());
        self::assertSame([], array_filter($this->agenda->events(90, '2026-03-10'), fn($e) => $e['kind'] === StandingReadingService::KIND));
        self::assertSame([], array_filter($this->agenda->events(90, '2026-03-09'), fn($e) => $e['kind'] === 'reading_stale'),
            '„Stand steht“ nach derselben Regel');
        $change = $this->readings->lastChange('strom', $this->meterId, '2026-03-09');
        self::assertSame([null, '2026-03-05'], [$change['source'], $change['changed_on']], 'wie ein Stand von Hand');
        // Rückgängig (wie die Prüfung der Zwischenablesungen): wieder ein Stand aus Home Assistant
        $this->readings->update('strom', $id, ['is_verified' => false]);
        self::assertSame(['2026-03-06', '2026-03-07', '2026-03-08', '2026-03-09'], $this->listed());
        self::assertCount(1, array_filter($this->agenda->events(90, '2026-03-09'), fn($e) => $e['kind'] === 'reading_stale'));
        // nur die Notiz des letzten Stands geändert („Sensor defekt“ sagt nicht, dass der Zähler stand): Der Stand bleibt,
        // die Lücke und „Stand steht“ bleiben auch, die übrigen stehenden Stände lassen sich entfernen
        $this->readings->update('strom', $id, ['note' => 'Sensor defekt']);
        self::assertTrue($this->byDay()['2026-03-09']['edited'] ?? null);
        self::assertSame(['2026-03-06', '2026-03-07', '2026-03-08'], $this->listed());
        self::assertCount(1, array_filter($this->agenda->events(90, '2026-03-09'), fn($e) => $e['kind'] === 'reading_stale'));
        self::assertCount(1, array_filter($this->agenda->events(90, '2026-03-10'), fn($e) => $e['kind'] === StandingReadingService::KIND));
    }

    /** Push, bearbeitet, Push am selben Tag: Der Merker bleibt, mit demselben und mit einem anderen Wert. */
    public function testAnotherPushOnTheSameDayKeepsTheMark(): void
    {
        $this->pushDays();
        $this->readings->update('strom', $this->id('2026-03-07'), ['counter' => 1033.4, 'note' => 'abgelesen']);
        self::assertSame('updated', $this->push('2026-03-07', 1033.4)['status']);
        $r = $this->byDay()['2026-03-07'];
        self::assertSame([true, 'ingest', 'abgelesen'], [$r['edited'] ?? null, $r['source'] ?? null, $r['note']]);
        self::assertSame(['2026-03-06', '2026-03-08', '2026-03-09'], $this->listed());
        $this->push('2026-03-07', 1033.5);
        $r = $this->byDay()['2026-03-07'];
        self::assertSame([true, 'ingest', 1033.5], [$r['edited'] ?? null, $r['source'] ?? null, (float)$r['counter']], 'anderer Wert: der Merker bleibt');
    }

    /** Was nicht als Bearbeiten zählt: der Ingest selbst, ein unverändert gespeicherter Dialog, Wege mit Herkunft, Stände von Hand. */
    public function testWhatDoesNotMarkAReading(): void
    {
        $this->pushDays();
        $days = $this->byDay();
        foreach ($days as $d => $r) self::assertArrayNotHasKey('edited', $r, "$d: Ingest allein");
        // der Dialog speichert ohne Änderung (er schickt Datum, Stand, Notiz, „geschätzt“ und „Nur für die Abrechnung“ mit)
        $this->readings->update('strom', $this->id('2026-03-06'), ['meter_id' => $this->meterId, 'date' => '2026-03-06', 'counter' => 1033.4,
            'note' => 'Home Assistant', 'is_estimated' => false, 'is_billing_only' => false]);
        self::assertArrayNotHasKey('edited', $this->byDay()['2026-03-06'], 'unverändert gespeichert');
        self::assertSame(['2026-03-06', '2026-03-07', '2026-03-08', '2026-03-09'], $this->listed());
        // ein anderer Weg mit Herkunft schreibt (wie der Ingest): kein Merker
        $this->readings->update('strom', $this->id('2026-03-08'), ['counter' => 1033.4, 'note' => 'aus der Datei', 'source' => 'csv']);
        self::assertArrayNotHasKey('edited', $this->byDay()['2026-03-08']);
        // ein Stand von Hand bekommt keinen Merker (er ist ohnehin der eigene)
        $own = $this->readings->create('strom', ['meter_id' => $this->meterId, 'date' => '2026-03-15', 'counter' => 1100.0]);
        $this->readings->update('strom', $own['id'], ['counter' => 1101.0, 'note' => 'korrigiert']);
        self::assertArrayNotHasKey('edited', $this->byDay()['2026-03-15']);
    }

    /**
     * E77 — Jeder Handgriff am Stand macht ihn zum eigenen: je Handgriff am stehenden Stand vom 07.03. (PATCH wie die
     * Oberfläche). Merker `edited`, außer bei „Nur für die Abrechnung“ (direkt gelesen).
     *
     * @return array<string, array{0: \Closure(self): array<string,mixed>, 1: bool}> Name → [PATCH, Merker erwartet]
     */
    public static function handlings(): array
    {
        return [
            'Foto anhängen'          => [fn(self $t): array => ['attachment_id' => $t->photo()], true],
            'Nur für die Abrechnung' => [fn(self $t): array => ['is_billing_only' => true], false],
            'an den Versorger gemeldet' => [fn(self $t): array => ['reported_on' => '2026-03-08'], true],
            'geschätzt'              => [fn(self $t): array => ['is_estimated' => true], true],
            'Preis'                  => [fn(self $t): array => ['price_cents' => '31,5'], true],
            'Uhrzeit'                => [fn(self $t): array => ['time_of_day' => '00:05'], true],
        ];
    }

    /** Ein Foto als Beleg (wie „Foto hinzufügen“). */
    public function photo(): string
    {
        return (string)(new AttachmentService($this->store, $this->settings, $this->i18n))->store(AttachmentServiceTest::JPEG, 'reading_photo')['id'];
    }

    #[DataProvider('handlings')]
    public function testEveryHandlingKeepsTheReading(\Closure $patch, bool $marked): void
    {
        $this->pushDays();
        $this->readings->update('strom', $this->id('2026-03-07'), $patch($this));
        $r = $this->byDay()['2026-03-07'];
        self::assertSame([$marked, 'ingest'], [($r['edited'] ?? false) === true, $r['source'] ?? null]);
        self::assertSame(['2026-03-06', '2026-03-08', '2026-03-09'], $this->listed(), 'der Stand bleibt stehen');
    }

    /** „Nur für die Abrechnung“ zurückgenommen (Rückgängig der Prüfung): wieder ein Stand aus Home Assistant. */
    public function testUndoingBillingOnlyBringsTheReadingBack(): void
    {
        $this->pushDays();
        $id = $this->id('2026-03-07');
        $this->readings->update('strom', $id, ['is_billing_only' => true]);
        self::assertSame(['2026-03-06', '2026-03-08', '2026-03-09'], $this->listed());
        $this->readings->update('strom', $id, ['is_billing_only' => false]);
        self::assertSame(['2026-03-06', '2026-03-07', '2026-03-08', '2026-03-09'], $this->listed());
        // am letzten Stand beendet „Nur für die Abrechnung“ die Lücke nicht (nur „Stand ist richtig“)
        $this->readings->update('strom', $this->id('2026-03-09'), ['is_billing_only' => true]);
        self::assertSame(['2026-03-06', '2026-03-07', '2026-03-08'], $this->listed());
    }

    /** Ein Foto entfernen ist auch ein Handgriff. */
    public function testRemovingAPhotoKeepsTheReading(): void
    {
        $this->pushDays();
        $id = $this->id('2026-03-07');
        $att = $this->photo();
        $this->store->write('strom/readings.json', array_map(fn($r) => $r['id'] === $id ? $r + ['attachment_id' => $att] : $r,
            (array)$this->store->read('strom/readings.json', [])));
        $this->readings->update('strom', $id, ['attachment_id' => null]);
        self::assertSame([true, null], [$this->byDay()['2026-03-07']['edited'] ?? null, $this->byDay()['2026-03-07']['attachment_id'] ?? null]);
        self::assertSame(['2026-03-06', '2026-03-08', '2026-03-09'], $this->listed());
    }

    /** Ein anderes Datum: der Stand vom 07.03. auf den leeren 08.03. verlegt (ohne Merker stünde er dort in der Liste). */
    public function testAnotherDateKeepsTheReading(): void
    {
        $this->pushDays();
        $this->readings->delete('strom', $this->id('2026-03-08'));
        $this->readings->update('strom', $this->id('2026-03-07'), ['date' => '2026-03-08']);
        self::assertTrue($this->byDay()['2026-03-08']['edited'] ?? null);
        self::assertSame(['2026-03-06', '2026-03-09'], $this->listed());
    }

    /** Ein anderer Zähler: ein Stand eines zweiten Zählers aus Home Assistant auf diesen umgehängt. */
    public function testAnotherMeterKeepsTheReading(): void
    {
        $this->pushDays();
        $this->readings->delete('strom', $this->id('2026-03-08'));
        $second = $this->meters->create('strom', ['name' => 'Zweitzähler', 'installed_on' => '2025-01-01']);
        $this->ingest->ingest(['utility' => 'strom', 'meter' => (string)$second['id'], 'value' => 1033.4, 'date' => '2026-03-08']);
        $moved = array_values(array_filter($this->readings->stored('strom', (string)$second['id']), fn($r) => $r['date'] === '2026-03-08'))[0];
        $this->readings->update('strom', (string)$moved['id'], ['meter_id' => $this->meterId]);
        self::assertSame([true, 'd1'], [$this->byDay()['2026-03-08']['edited'] ?? null, $this->byDay()['2026-03-08']['device_id'] ?? null]);
        self::assertSame(['2026-03-06', '2026-03-07', '2026-03-09'], $this->listed());
    }

    /** Einen Verdacht bestätigen ist ein Handgriff: Merker (ein bestätigter fallender Stand beginnt ohnehin eine neue Reihe). */
    public function testConfirmingASuspectMarksTheReading(): void
    {
        $this->pushDays(['2026-03-07' => 1030.0]);
        self::assertTrue($this->byDay()['2026-03-07']['is_suspect'] ?? null, 'Ausgangslage: fallender Wert');
        $this->readings->update('strom', $this->id('2026-03-07'), ['is_suspect' => false]);
        $r = $this->byDay()['2026-03-07'];
        self::assertSame([true, null], [$r['edited'] ?? null, $r['is_suspect'] ?? null]);
    }

    /** Der Merker reist mit der Sicherung und hält die Regel für gespeicherte Felder ein. */
    public function testTheMarkTravelsThroughTheBackup(): void
    {
        $this->pushDays();
        $this->readings->update('strom', $this->id('2026-03-07'), ['note' => 'Sensor neu gestartet']);
        $backup = new BackupService($this->store, $this->i18n);
        $export = $backup->export(false);
        $this->setReadings('strom', $this->meterId, []);
        $backup->import($export, false, true);
        self::assertTrue($this->byDay()['2026-03-07']['edited'] ?? null, 'Rundreise');
        self::assertSame(['2026-03-06', '2026-03-08', '2026-03-09'], $this->listed());
        self::assertSame([], FieldRules::problems(['meter_id' => 'm', 'date' => '2026-03-07', 'counter' => 1.0, 'edited' => true], 'readings'));
        self::assertSame(['bool:edited'], FieldRules::problems(['meter_id' => 'm', 'date' => '2026-03-07', 'counter' => 1.0, 'edited' => 'vielleicht'], 'readings'));
        // das Einspielen prüft den Merker wie die anderen Wahrheitswerte der Ablesung: unlesbar ist ein Wert, den es wie
        // gesichert übernimmt und zählt (`outdated`, wie der Bestand ihn meldet), kein Problem
        foreach ($export['utilities']['strom']['readings'] as $i => $r) {
            if (($r['edited'] ?? null) === true) $export['utilities']['strom']['readings'][$i]['edited'] = 'vielleicht';
        }
        $report = $backup->import($export, false, true);
        self::assertSame([], $report['problems']);
        self::assertSame(['strom/readings' => 1], (array)$report['outdated']);
        // ein Wahrheitswert als Text (Sicherung von Hand bearbeitet): als Wahrheitswert eingespielt, „false“ ist kein Merker
        foreach ($export['utilities']['strom']['readings'] as $i => $r) {
            if (($r['date'] ?? null) === '2026-03-07') $export['utilities']['strom']['readings'][$i]['edited'] = 'false';
            if (($r['date'] ?? null) === '2026-03-08') $export['utilities']['strom']['readings'][$i]['edited'] = 'true';
        }
        $report = $backup->import($export, false, true);
        self::assertSame([[], []], [$report['problems'], (array)$report['outdated']]);
        $days = $this->byDay();
        self::assertSame([false, true], [$days['2026-03-07']['edited'] ?? null, $days['2026-03-08']['edited'] ?? null]);
        self::assertSame(['2026-03-06', '2026-03-07', '2026-03-09'], $this->listed());
    }

    /** #118: Ein Import, der den Wert ersetzt, gibt seine Herkunft und nimmt den Merker; derselbe Wert ändert nichts. */
    public function testAReplacingImportTakesItsSourceAndDropsTheMark(): void
    {
        $this->pushDays();
        $this->readings->update('strom', $this->id('2026-03-07'), ['note' => 'Sensor neu gestartet']);
        $this->readings->update('strom', $this->id('2026-03-08'), ['note' => 'auch hier']);
        // die Aufrufer (CSV-Import, Umzug) reichen die gespeicherte Notiz mit, wenn die Datei keine hat
        $this->readings->upsertMany('strom', $this->meterId, [['date' => '2026-03-07', 'counter' => 1033.4, 'note' => 'Sensor neu gestartet'],
            ['date' => '2026-03-08', 'counter' => 1040.0, 'note' => 'auch hier']], 'csv');
        $days = $this->byDay();
        self::assertSame([true, 'ingest'], [$days['2026-03-07']['edited'] ?? null, $days['2026-03-07']['source'] ?? null], 'derselbe Wert: bleibt, wie er ist');
        self::assertSame([null, 'csv'], [$days['2026-03-08']['edited'] ?? null, $days['2026-03-08']['source'] ?? null],
            'anderer Wert: Herkunft des Imports, kein Merker');
        // ohne Herkunft des Imports (null): wie ein Stand von Hand
        $this->readings->upsertMany('strom', $this->meterId, [['date' => '2026-03-09', 'counter' => 1050.0]], null);
        self::assertArrayNotHasKey('source', $this->byDay()['2026-03-09']);
    }
}
