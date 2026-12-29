<?php
declare(strict_types=1);

namespace Energietracker\Tests\Support;

use Energietracker\Services\ReadingService;
use Energietracker\Services\SettingsService;
use Energietracker\Storage\JsonStore;
use Energietracker\Support\FieldRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.1 (#160) — Was nach einem Schreiben gemerkt bleibt, muss dasselbe sagen wie frisch gelesen: die Sicht der Rechnung
 * (FieldRules::view prüft nur geänderte Zeilen), die Einstellungen (SettingsService, nur nach einem Schreiben an
 * settings.json neu) und die Reihenfolge der Ablesungen. Geprüft mit zufälligen Änderungen, je Schritt gegen einen frischen
 * Lauf.
 */
#[CoversClass(FieldRules::class)]
#[CoversClass(JsonStore::class)]
#[CoversClass(SettingsService::class)]
#[CoversClass(ReadingService::class)]
final class FieldRulesViewReuseTest extends ServiceTestCase
{
    /** Eine Zeile, die ohne Fund ist, in anderer Form gespeichert, mit unbrauchbarem Feld oder ganz unbrauchbar. */
    private static function row(string $pot, int $i): mixed
    {
        $form = mt_rand(0, 11);
        $day = date('Y-m-d', strtotime('2024-01-01 +' . mt_rand(0, 900) . ' days'));
        $row = $pot === 'readings'
            ? ['id' => "r$i", 'meter_id' => 'm' . mt_rand(1, 2), 'device_id' => 'd', 'date' => $day, 'counter' => mt_rand(0, 9000) / 4, 'is_estimated' => false]
            : ['id' => "c$i", 'meter_id' => 'm1', 'start' => $day, 'is_shadow' => false, 'working_prices' => [['from' => $day, 'ct_per_kwh' => 30.5]]];
        $list = $pot === 'readings' ? 'counter' : 'working_prices';
        return match ($form) {
            0 => ['is_estimated' => 'false', 'is_shadow' => 'nein'] + $row,           // andere Form: gilt als false
            1 => [$list => $pot === 'readings' ? '12.5' : [['from' => $day, 'ct_per_kwh' => '30,5'], 'kein Objekt']] + $row,
            2 => ['note' => ['x'], 'notes' => ['x']] + $row,                           // Feld unbrauchbar
            3 => [$pot === 'readings' ? 'date' : 'start' => '0150-01-01'] + $row,      // Datensatz unbrauchbar
            4 => 'kein Objekt',
            default => $row,
        };
    }

    /** @return array<string, array{0:string, 1:bool}> Topf, im Stapel */
    public static function pots(): array
    {
        return ['Ablesungen im Stapel' => ['readings', true], 'Ablesungen auf der Platte' => ['readings', false],
            'Verträge im Stapel' => ['contracts', true], 'Verträge auf der Platte' => ['contracts', false]];
    }

    #[DataProvider('pots')]
    public function testAfterEveryChangeTheViewIsTheOneOfAFreshRead(string $pot, bool $batch): void
    {
        mt_srand(crc32($pot) + (int)$batch);
        $file = "strom/$pot.json";
        $run = function () use ($pot, $file): void {
            $rows = [];
            for ($i = 0; $i < 25; $i++) $rows[] = self::row($pot, $i);
            $this->store->write($file, $rows);
            for ($step = 0; $step < 160; $step++) {
                $rows = $this->store->read($file, []);
                $at = mt_rand(0, max(0, count($rows) - 1));
                switch (mt_rand(0, 7)) {
                    case 0: array_splice($rows, $at, 0, [self::row($pot, 100 + $step)]); break;   // einfügen
                    case 1: $rows[] = self::row($pot, 100 + $step); break;                          // anhängen
                    case 2: array_splice($rows, $at, 1); break;                                     // löschen
                    case 3: $rows[$at] = self::row($pot, 100 + $step); break;                       // ersetzen
                    case 4: $j = mt_rand(0, max(0, count($rows) - 1)); if ($rows !== [] && array_is_list($rows)) [$rows[$at], $rows[$j]] = [$rows[$j], $rows[$at]]; break;
                    case 5: if (is_array($rows[$at] ?? null)) $rows[$at]['note'] = "Notiz $step"; break;
                    case 6: $rows = array_reverse($rows); break;
                    case 7: if ($step % 5 === 0) $rows = ['a' => self::row($pot, $step), 7 => self::row($pot, $step + 1)] + $rows; break;   // keine Liste mehr
                }
                if ($step % 9 === 0) $rows = array_values($rows);
                $this->store->write($file, $rows);
                $view = FieldRules::view($this->store, $file, $pot);
                FieldRules::reset();
                $fresh = FieldRules::view($this->store, $file, $pot);
                self::assertSame($fresh, $view, "Schritt $step");
                // jeder zweite Schritt baut auf der wiederverwendeten Sicht auf, nicht auf der frischen
                if ($step % 2) {
                    FieldRules::reset();
                    $this->store->write($file, array_slice($rows, 0, -1));
                    FieldRules::view($this->store, $file, $pot);
                    $this->store->write($file, $rows);
                    FieldRules::view($this->store, $file, $pot);
                }
            }
        };
        $batch ? $this->store->batch($run) : $run();
    }

    public function testOnlyTheChangedRowIsCheckedAgain(): void
    {
        $rows = [];
        for ($i = 0; $i < 500; $i++) $rows[] = ['id' => "r$i", 'meter_id' => 'm', 'date' => date('Y-m-d', strtotime("2024-01-01 +$i days")), 'counter' => $i];
        $this->store->write('strom/readings.json', $rows);
        FieldRules::view($this->store, 'strom/readings.json', 'readings');
        self::assertSame(500, FieldRules::checked());
        array_splice($rows, 200, 0, [['id' => 'neu', 'meter_id' => 'm', 'date' => '2024-07-19', 'counter' => 200.5]]);
        $this->store->write('strom/readings.json', $rows);
        FieldRules::view($this->store, 'strom/readings.json', 'readings');
        self::assertSame(501, FieldRules::checked(), 'nur der eingefügte Stand');
        $this->store->write('gas/readings.json', []);
        FieldRules::view($this->store, 'strom/readings.json', 'readings');
        self::assertSame(501, FieldRules::checked(), 'eine andere Datei geändert: nichts neu');
    }

    /** Wirft ein Stapel, gilt wieder die Datei: Weder Sicht noch Einstellungen behalten, was nur im Stapel stand. */
    public function testAnAbandonedBatchLeavesNothingBehind(): void
    {
        $this->store->write('strom/readings.json', [['id' => 'r1', 'meter_id' => 'm', 'date' => '2024-01-01', 'counter' => 1]]);
        $before = FieldRules::view($this->store, 'strom/readings.json', 'readings');
        $this->settings->set(['wohnflaeche_m2' => 80]);
        try {
            $this->store->batch(function (): void {
                $this->store->write('strom/readings.json', []);
                $this->settings->set(['wohnflaeche_m2' => 120]);
                self::assertSame([], FieldRules::view($this->store, 'strom/readings.json', 'readings')[0]);
                self::assertEquals(120, $this->settings->get('wohnflaeche_m2'));
                throw new \RuntimeException('abgebrochen');
            });
        } catch (\RuntimeException) {
        }
        self::assertSame($before, FieldRules::view($this->store, 'strom/readings.json', 'readings'));
        self::assertEquals(80, $this->settings->get('wohnflaeche_m2'));
    }

    public function testSettingsFollowTheirFileAndTheValuesOfTheHouse(): void
    {
        self::assertNotSame('nl', $this->settings->get('language'));
        // ein anderer Prozess schreibt settings.json, danach schreibt diese Anfrage eine andere Datei
        (new JsonStore($this->dataDir))->write('settings.json', ['language' => 'nl', 'setup_pending' => true]);
        $this->store->write('strom/readings.json', []);
        self::assertSame('nl', $this->settings->get('language'));

        // die Stufe ohne gespeicherte Wahl hängt an den Werten des Hauses, nicht an settings.json
        $this->settings->attachValuesCheck(fn(): bool => $this->store->read('strom/readings.json', []) === []);
        self::assertSame('beginner', $this->settings->get('ui_level'));
        $this->readings->create('strom', ['date' => '2025-01-01', 'counter' => 1]);
        self::assertNotSame('beginner', $this->settings->get('ui_level'), 'der erste Wert zählt sofort');
    }

    /** Angelegt in zufälliger Reihenfolge, mit gleichen Tagen: geordnet wie bisher, gleiche Tage in der Reihenfolge der Eingabe. */
    public function testReadingsStayInOrderHoweverTheyArrive(): void
    {
        mt_srand(7);
        foreach ([true, false] as $batch) {
            $want = [];
            $this->store->write('strom/readings.json', []);
            $run = function () use (&$want): void {
                for ($i = 0; $i < 140; $i++) {
                    $day = date('Y-m-d', strtotime('2024-01-01 +' . mt_rand(0, 60) . ' days'));
                    if ($want !== [] && mt_rand(0, 4) === 0) {
                        // Tag ändern: ans Ende der Stände dieses Tages, wie eine stabile Sortierung der bisherigen Liste
                        $at = mt_rand(0, count($want) - 1);
                        $this->readings->update('strom', $want[$at]['id'], ['date' => $day]);
                        $want[$at]['date'] = $day;
                    } else {
                        $r = $this->readings->create('strom', ['date' => $day, 'counter' => $i]);
                        $want[] = ['id' => $r['id'], 'date' => $day];
                    }
                    usort($want, fn($a, $b) => strcmp($a['date'], $b['date']));
                    $have = array_map(fn($r) => ['id' => $r['id'], 'date' => $r['date']], $this->readings->stored('strom', 'm_strom_default'));
                    self::assertSame($want, $have, "Schritt $i");
                    self::assertSame(array_column($want, 'id'), array_column($this->store->read('strom/readings.json', []), 'id'), 'ebenso in der Datei');
                    $first = array_values(array_filter($want, fn($w) => $w['date'] === $day))[0]['id'];
                    self::assertSame($first, ReadingService::onDay($this->readings->stored('strom', 'm_strom_default'), $day)['id'], 'der erste Stand des Tages');
                    self::assertNull(ReadingService::onDay($this->readings->stored('strom', 'm_strom_default'), '2023-12-31'));
                    self::assertNull(ReadingService::onDay($this->readings->stored('strom', 'm_strom_default'), '2030-01-01'));
                }
            };
            $batch ? $this->store->batch($run) : $run();
        }
    }
}
