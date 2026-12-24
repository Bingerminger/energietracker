<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Services\ClimateNormalService;
use Energietracker\Services\DemoService;
use Energietracker\Services\TemperatureService;
use Energietracker\Storage\JsonStore;
use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.15.0 (#112) — Der Rückweg aus dem Beispielhaushalt stellt den Datenordner wieder her, wie er vor dem Beispiel war,
 * **Datei für Datei** (ohne `cache/`, `backups/` und Protokolle), auch das Klimanormal. Es ist kein Topf der Sicherung
 * (DemoService::importClimateNormal); bis v3.14 blieb das Normal des Beispiels nach „Zum Stand davor“ liegen, und ein
 * eigenes Normal eines anderen Orts überschrieb das Laden. Die Prüfung über die API allein sah das nicht.
 *
 * Ausgangslagen: ohne Normal, mit eigenem Normal eines anderen Orts, mit einem aktuellen Normal am Ort des Beispiels (das
 * Laden lässt es stehen), Wechsel zwischen zwei Beispielen; beide Wege („Zum Stand davor“, „Leer anfangen“).
 */
#[CoversNothing]
final class DemoLeaveFolderTest extends HttpServerTestCase
{
    protected bool $defaultMeters = false;

    /**
     * Ordner und Dateien, die der Vergleich auslässt: Zwischenergebnisse, Sicherungen, Protokolle und Sperrdateien (leer,
     * ohne Daten; das Verwerfen offener Vorschläge der KI legt `mcp/.pending.lock` an, auch wenn es keinen gibt)
     */
    private const SKIP = ['#^cache/#', '#^backups/#', '#^logs/#', '#\.log$#', '#(^|/)\.[a-z_-]+\.lock$#'];

    /** @return array{status:int, body:string, data:mixed} */
    private function call(string $method, string $path, mixed $payload = null): array
    {
        $r = $this->request($method, $path, ['Content-Type: application/json', "Origin: {$this->base}", 'X-ET-Language: de'],
            $payload === null ? null : json_encode($payload));
        $j = json_decode($r['body'], true);
        return ['status' => $r['status'], 'body' => $r['body'], 'data' => $j['data'] ?? null];
    }

    /** @return array<string,string> relativer Pfad → Inhalt (ohne SKIP) */
    private function folder(): array
    {
        $out = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->dataDir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if (!$f->isFile()) continue;
            $rel = substr($f->getPathname(), strlen($this->dataDir) + 1);
            foreach (self::SKIP as $re) if (preg_match($re, $rel)) continue 2;
            $out[$rel] = (string)file_get_contents($f->getPathname());
        }
        ksort($out);
        return $out;
    }

    /**
     * Unterschiede zweier Stände, Datei für Datei. Das Klimanormal zählt Byte für Byte. Für die Töpfe der Sicherung zwei
     * benannte Ausnahmen, beide aus dem Einspielen einer Sicherung (BackupService::import), nicht aus dem Beispiel:
     *  - eine Datei, die vorher fehlte und danach ein leerer Topf ist (`[]`): Das Einspielen schreibt jeden Topf, auch einen,
     *    den es vorher nicht als Datei gab; die App liest beides gleich (JsonStore::read: fehlende Datei → Vorgabe `[]`);
     *  - dieselben Daten in anderer Schreibweise: `intervals.json` mit `"samples": {}` kommt als `"samples": []` zurück
     *    (die Sicherung liest JSON als Liste); verglichen wird dann der gelesene Inhalt;
     *  - das Personenverzeichnis mit denselben Personen und einem Zähler `last_no`, der nicht zurückgeht
     *    (PeopleService::mergeForImport: eine neue Person bekommt nie eine Nummer, die hier schon vergeben war, auch
     *    nicht eine aus dem Beispiel).
     *
     * @param array<string,string> $a
     * @param array<string,string> $b
     * @return list<string>
     */
    private static function diff(array $a, array $b): array
    {
        $out = [];
        $empty = fn(?string $s): bool => $s === null || in_array(trim($s), ['[]', '{}'], true);
        $people = fn(?string $s): array => (array)(json_decode((string)$s, true) ?: []) + ['last_no' => 0, 'people' => []];
        foreach (array_unique([...array_keys($a), ...array_keys($b)]) as $rel) {
            $x = $a[$rel] ?? null;
            $y = $b[$rel] ?? null;
            if ($x === $y) continue;
            if ($rel === 'people.json' && $people($x)['people'] === $people($y)['people']
                && $people($y)['last_no'] >= $people($x)['last_no']) continue;
            if ($rel !== ClimateNormalService::FILE && $empty($x) && $empty($y)) continue;
            if ($rel !== ClimateNormalService::FILE && $x !== null && $y !== null && str_ends_with($rel, '.json')
                && json_decode($x, true) === json_decode($y, true)) continue;
            $cut = fn(?string $s): string => $s === null ? '–' : (string)preg_replace('/\s+/', ' ', substr($s, 0, 160));
            $out[] = $rel . ($x === null ? ' (neu)' : ($y === null ? ' (fehlt)' : ' (anders)')) . ": {$cut($x)} → {$cut($y)}";
        }
        sort($out);
        return $out;
    }

    /** Ein eigener kleiner Haushalt: Strom mit zwei Ständen und einem Vertrag, Einrichtung fertig. */
    private function own(): void
    {
        $setup = $this->call('POST', '/api/household/setup', ['utilities' => ['strom']]);
        self::assertSame(200, $setup['status'], $setup['body']);
        $id = (string)$setup['data']['created'][0]['id'];
        foreach (['2025-01-01' => 1000, '2025-03-01' => 1450] as $d => $c) {
            self::assertSame(201, $this->call('POST', '/api/utility/strom/readings', ['meter_id' => $id, 'date' => $d, 'counter' => $c])['status']);
        }
        self::assertSame(200, $this->call('PATCH', '/api/settings', ['setup_pending' => false, 'wohnflaeche_m2' => 77])['status']);
    }

    /** @return array<string,mixed> das Normal der Beispieldaten (Leipzig) */
    private static function sample(): array
    {
        return json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/demo-data/climate_normal.json'), true);
    }

    /**
     * Ein eigenes Normal an einem anderen Ort (erfunden: Musterstadt) und der Standort dazu, so geschrieben wie ein
     * Wetterabgleich (JsonStore wie ClimateNormalService::save).
     */
    private function ownNormalElsewhere(): void
    {
        $n = ['latitude' => 50.1, 'longitude' => 8.6, 'fetched_at' => '2026-01-05T08:00:00+01:00'] + self::sample();
        $n['hdd']['15.0']['mean'][0] = 401.5;   // anderes Klima
        (new JsonStore($this->dataDir))->write(ClimateNormalService::FILE, $n);
        self::assertSame(200, $this->call('PATCH', '/api/settings', ['location_name' => 'Musterstadt', 'latitude' => 50.1, 'longitude' => 8.6])['status']);
    }

    private function load(string $persona): void
    {
        $r = $this->call('POST', '/api/demo/import', ['force' => true, 'persona' => $persona]);
        self::assertSame(200, $r['status'], substr($r['body'], 0, 400));
    }

    private function leave(string $to): void
    {
        $r = $this->call('POST', '/api/demo/leave', ['to' => $to]);
        self::assertSame(200, $r['status'], $r['body']);
    }

    public function testBackToBeforeRestoresTheFolderWithoutANormal(): void
    {
        $this->startServer(['language' => 'de']);
        $this->own();
        $before = $this->folder();
        self::assertArrayNotHasKey(ClimateNormalService::FILE, $before, 'Vorbedingung: kein Normal');
        $this->load('mieterin');
        self::assertFileExists($this->dataDir . '/' . ClimateNormalService::FILE, 'Vorbedingung: das Beispiel bringt sein Normal');
        $this->leave('before');
        self::assertSame([], self::diff($before, $this->folder()), 'Stand wie davor, Datei für Datei');
        self::assertFileDoesNotExist($this->dataDir . '/' . ClimateNormalService::FILE, 'kein Normal des Beispiels im eigenen Haus');
    }

    public function testBackToBeforeBringsBackTheOwnNormalOfAnotherPlace(): void
    {
        $this->startServer(['language' => 'de']);
        $this->own();
        $this->ownNormalElsewhere();
        $before = $this->folder();
        $this->load('eigenheim-klassisch');
        self::assertSame(self::sample(), json_decode((string)file_get_contents($this->dataDir . '/' . ClimateNormalService::FILE), true),
            'Vorbedingung: im Beispiel rechnet das Normal des Beispiels');
        $this->leave('before');
        self::assertSame([], self::diff($before, $this->folder()), 'Stand wie davor, Datei für Datei');
        self::assertSame($before[ClimateNormalService::FILE], (string)file_get_contents($this->dataDir . '/' . ClimateNormalService::FILE),
            'das eigene Normal, Byte für Byte');
    }

    public function testANormalOfTheSamplePlaceThatStaysIsNotDeleted(): void
    {
        $this->startServer(['language' => 'de']);
        $this->own();
        // aktuell für den Ort des Beispiels (dieselbe Referenzperiode): das Laden lässt es stehen
        (new JsonStore($this->dataDir))->write(ClimateNormalService::FILE, ['fetched_at' => '2026-02-01T09:00:00+01:00'] + self::sample());
        $before = $this->folder();
        $this->load('mieterin');
        $this->leave('before');
        self::assertSame([], self::diff($before, $this->folder()));
        self::assertSame($before[ClimateNormalService::FILE], (string)file_get_contents($this->dataDir . '/' . ClimateNormalService::FILE));
    }

    public function testSwitchingBetweenSamplesKeepsTheNormalOfTheOwnHouse(): void
    {
        $this->startServer(['language' => 'de']);
        $this->own();
        $this->ownNormalElsewhere();
        $before = $this->folder();
        $this->load('mieterin');
        $this->load('eigenheim-modern');
        $this->leave('before');
        self::assertSame([], self::diff($before, $this->folder()), 'der Stand vor dem ersten Beispiel, samt Normal');
    }

    /**
     * Die Markierung sagt, ob vorher ein Normal da war (`climate_normal`, lesend auch in GET /api/settings); die Ablage
     * daneben ist kein Topf der Sicherung. Eine Markierung aus v3.14 kennt die Angabe nicht: Dann bleibt das Normal beim
     * Verlassen, wie es ist (wie bisher), und rechnet nur am passenden Ort (ClimateNormalService::get).
     */
    public function testTheMarkerSaysWhetherANormalWasThereAndAnOldMarkerLeavesItAsItIs(): void
    {
        $this->startServer(['language' => 'de']);
        $this->own();
        $this->ownNormalElsewhere();
        $this->load('mieterin');
        self::assertTrue($this->json('GET', '/api/settings')['demo_household']['climate_normal'] ?? null, 'ein Normal war da');
        self::assertFileExists($this->dataDir . '/' . DemoService::CLIMATE_BEFORE, 'in der Ablage');
        $backup = $this->json('GET', '/api/backup/export');
        self::assertArrayNotHasKey('climate_normal', $backup, 'kein Topf der Sicherung');
        self::assertStringNotContainsString('"hdd"', (string)json_encode($backup), 'auch nicht als Inhalt');

        // eine Markierung wie aus v3.14 (ohne die Angabe, ohne Ablage)
        $store = new JsonStore($this->dataDir);
        $s = $store->read('settings.json', []);
        unset($s[DemoService::MARKER]['climate_normal']);
        $store->write('settings.json', $s);
        $store->delete(DemoService::CLIMATE_BEFORE);
        $demo = (string)file_get_contents($this->dataDir . '/' . ClimateNormalService::FILE);
        $this->leave('before');
        self::assertSame($demo, (string)file_get_contents($this->dataDir . '/' . ClimateNormalService::FILE), 'wie bisher: das Normal bleibt');

        $this->startServer(['language' => 'de']);
        $this->own();
        $this->load('mieterin');
        self::assertFalse($this->json('GET', '/api/settings')['demo_household']['climate_normal'] ?? null, 'kein Normal davor');
        self::assertSame(['climate_normal' => null, 'weather_sync' => null], (new JsonStore($this->dataDir))->read(DemoService::CLIMATE_BEFORE, []),
            'die Ablage sagt: weder Normal noch Zwischenstand des Abgleichs');
    }

    /**
     * Ein Wetterabgleich im Beispiel schreibt seinen Zwischenstand (`weather_sync.json`) für den Ort des Beispiels; der gehört
     * wie das Normal zum Rückweg (kein Topf der Sicherung). „Zum Stand davor“ bringt den eigenen zurück oder keinen, Datei
     * für Datei ohne Ausnahme dafür. Der Abgleich ist hier so geschrieben, wie TemperatureService ihn ablegt (der Testserver
     * ruft das Wetter nicht ab).
     */
    public function testBackToBeforeRestoresTheStateOfTheWeatherSync(): void
    {
        $sync = fn(string $day, float $lat, float $lon) => (new JsonStore($this->dataDir))->write(TemperatureService::META_FILE,
            ['last_sync_date' => $day, 'last_sync_at' => $day . 'T06:00:00+01:00', 'latitude' => $lat, 'longitude' => $lon]);

        $this->startServer(['language' => 'de']);
        $this->own();
        $this->ownNormalElsewhere();
        $sync('2026-12-01', 50.1, 8.6);
        $before = $this->folder();
        $this->load('eigenheim-klassisch');
        $sync('2026-12-15', 51.34, 12.37);   // Abgleich im Beispiel
        $this->leave('before');
        self::assertSame([], self::diff($before, $this->folder()), 'Stand wie davor, samt Zwischenstand des Abgleichs');

        $this->startServer(['language' => 'de']);
        $this->own();
        $before = $this->folder();
        self::assertArrayNotHasKey(TemperatureService::META_FILE, $before, 'Vorbedingung: kein Abgleich');
        $this->load('mieterin');
        $sync('2026-12-15', 51.34, 12.37);
        $this->leave('before');
        self::assertSame([], self::diff($before, $this->folder()), 'Stand wie davor: kein Zwischenstand');
    }

    /**
     * v3.15.0 (#119) — die Antwort des Ladens nennt die Sicherung dieses Einspielens wie „Daten und Sicherung“ sie listet
     * (`backup`: Anlass, Zeitpunkt), damit die Meldung danach nicht den Dateinamen zeigt (lib/demo.js).
     */
    public function testTheImportNamesItsBackupByOccasionAndTime(): void
    {
        $this->startServer(['language' => 'de']);
        $this->own();
        $r = $this->call('POST', '/api/demo/import', ['force' => true, 'persona' => 'mieterin']);
        self::assertSame(200, $r['status'], substr($r['body'], 0, 400));
        $b = $r['data']['backup'] ?? null;
        self::assertIsArray($b);
        self::assertSame([$r['data']['auto_snapshot_before_restore'], 'demo'], [$b['name'], $b['reason']]);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/', (string)$b['created_at']);
        $listed = array_column($this->json('GET', '/api/backup/snapshots'), null, 'name')[$b['name']] ?? null;
        self::assertSame($listed, $b, 'dieselbe Angabe wie in der Liste der gespeicherten Sicherungen');
    }

    /** „Ganz leer“ im Beispiel lässt das Normal wie bisher und nimmt die Ablage mit der Markierung weg. */
    public function testCompletelyEmptyInTheSampleDropsTheStoredNormal(): void
    {
        $this->startServer(['language' => 'de']);
        $this->own();
        $this->ownNormalElsewhere();
        $this->load('mieterin');
        $demo = (string)file_get_contents($this->dataDir . '/' . ClimateNormalService::FILE);
        $r = $this->call('POST', '/api/household/reset', ['mode' => 'empty', 'confirm' => 'NEU']);
        self::assertSame(200, $r['status'], $r['body']);
        self::assertSame($demo, (string)file_get_contents($this->dataDir . '/' . ClimateNormalService::FILE), 'das Normal bleibt, wie es ist');
        self::assertFileDoesNotExist($this->dataDir . '/' . DemoService::CLIMATE_BEFORE, 'die Ablage geht');
    }

    /**
     * „Leer anfangen“ geht den Weg von „Ganz leer“ (HouseholdService::emptyHousehold), und „Ganz leer“ lässt das Normal, wie
     * es ist. Für das eigene Haus unter dem Beispiel heißt das: sein Normal (oder keins), nicht das des Beispiels.
     */
    public function testStartEmptyLeavesTheNormalOfTheOwnHouse(): void
    {
        $this->startServer(['language' => 'de']);
        $this->own();
        $this->ownNormalElsewhere();
        $own = (string)file_get_contents($this->dataDir . '/' . ClimateNormalService::FILE);
        $this->load('mieterin');
        $this->leave('empty');
        self::assertSame($own, (string)file_get_contents($this->dataDir . '/' . ClimateNormalService::FILE), 'das eigene Normal');

        $this->startServer(['language' => 'de']);
        $this->own();
        $this->load('mieterin');
        $this->leave('empty');
        self::assertFileDoesNotExist($this->dataDir . '/' . ClimateNormalService::FILE, 'ohne eigenes Normal keins');
    }
}
