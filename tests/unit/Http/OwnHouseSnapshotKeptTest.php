<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Services\BackupService;
use Energietracker\Services\I18nService;
use Energietracker\Services\SettingsService;
use Energietracker\Storage\JsonStore;
use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.15.0 (B-50) — Die Sicherung des eigenen Hauses vor einem Beispielhaushalt bleibt, wenn es danach leer weitergeht
 * („Beispielhaushalt verlassen → Leer anfangen“, „Neu anfangen → Ganz leer“ im Beispiel). Bis v3.14 hing der Schutz an
 * der Markierung des Beispiels; nach dem Leeren war sie weg, und die Sicherung alterte wie jede automatische (drei je
 * Anlass, ältere nach 30 Tagen). Jetzt reist die Kennzeichnung mit der Datei (`own-house-…`, Anlass `own_house`), die
 * Zeit der Datei bleibt, und die Aufbewahrung lässt sie aus. Ohne eigenes Haus darunter (leeres Haus, Beispiel auf
 * Beispiel) und beim Weg „zum Stand davor“ ändert sich nichts.
 */
#[CoversNothing]
final class OwnHouseSnapshotKeptTest extends HttpServerTestCase
{
    protected bool $defaultMeters = false;

    /** @return array{status:int, body:string, data:mixed} */
    private function call(string $method, string $path, mixed $payload = null): array
    {
        $r = $this->request($method, $path, ['Content-Type: application/json', "Origin: {$this->base}", 'X-ET-Language: de'],
            $payload === null ? null : json_encode($payload));
        return ['status' => $r['status'], 'body' => $r['body'], 'data' => json_decode($r['body'], true)['data'] ?? null];
    }

    private function own(): void
    {
        $setup = $this->call('POST', '/api/household/setup', ['utilities' => ['strom']]);
        self::assertSame(200, $setup['status'], $setup['body']);
        $id = (string)$setup['data']['created'][0]['id'];
        self::assertSame(201, $this->call('POST', '/api/utility/strom/readings', ['meter_id' => $id, 'date' => '2025-01-01', 'counter' => 1000])['status']);
        $this->call('PATCH', '/api/settings', ['setup_pending' => false]);
    }

    private function load(string $persona = 'mieterin'): string
    {
        $r = $this->call('POST', '/api/demo/import', ['force' => true, 'persona' => $persona]);
        self::assertSame(200, $r['status'], substr($r['body'], 0, 300));
        return (string)$this->json('GET', '/api/demo/status')['household']['snapshot'];
    }

    /** @return array<string,array{name:string,reason:string,created_at:string}> Name → Snapshot */
    private function snapshots(): array
    {
        $out = [];
        foreach ((array)$this->json('GET', '/api/backup/snapshots') as $s) $out[$s['name']] = $s;
        return $out;
    }

    /** Alle Snapshots 40 Tage alt machen und die Aufbewahrung laufen lassen (ein neuer Snapshot rotiert). */
    private function ageAndRotate(): void
    {
        $dir = $this->dataDir . '/backups';
        foreach (glob("$dir/*.json") ?: [] as $f) touch($f, time() - 40 * 86400);
        $store = new JsonStore($this->dataDir);
        $settings = new SettingsService($store);
        $backups = new BackupService($store, new I18nService(dirname(__DIR__, 3) . '/public/locales', $settings));
        // vier Läufe je Anlass: Die drei neuesten automatischen bleiben immer, ältere nach 30 Tagen gehen
        for ($i = 0; $i < 4; $i++) foreach (['pre-demo-', 'pre-reset-', 'pre-restore-'] as $p) $backups->saveSnapshot($p);
    }

    public function testLeaveEmptyKeepsTheOwnHouseForGood(): void
    {
        $this->startServer(['language' => 'de']);
        $this->own();
        $pre = $this->load();
        $created = $this->snapshots()[$pre]['created_at'] ?? null;
        self::assertNotNull($created, 'Vorbedingung: der Rückweg liegt da');

        $r = $this->call('POST', '/api/demo/leave', ['to' => 'empty']);
        self::assertSame(200, $r['status'], $r['body']);
        $kept = BackupService::OWN_HOUSE_PREFIX . substr($pre, strlen('pre-demo-'));
        $list = $this->snapshots();
        self::assertArrayNotHasKey($pre, $list);
        self::assertSame(['own_house', $created], [$list[$kept]['reason'] ?? null, $list[$kept]['created_at'] ?? null], 'Anlass neu, Zeit wie vorher');
        self::assertSame($kept, $r['data']['backup']['name'] ?? null, 'die Meldung zeigt auf die Sicherung, die bleibt');
        self::assertTrue((bool)($r['data']['own_house'] ?? false));

        // drei eigene Häuser aus früheren Runden: Auch das vierte bleibt („die drei neuesten bleiben“ gilt hier nicht)
        $dir = $this->dataDir . '/backups';
        $houses = [$kept];
        foreach ([1, 2, 3] as $n) {
            $houses[] = $name = BackupService::OWN_HOUSE_PREFIX . "2020-01-0{$n}_120000.json";
            copy("$dir/$kept", "$dir/$name");
        }
        $this->ageAndRotate();
        $after = $this->snapshots();
        self::assertArrayHasKey($kept, $after, 'nach 30 Tagen und vielen neueren Snapshots noch da');
        $old = array_keys(array_filter($after, fn($s) => strtotime($s['created_at']) < time() - 30 * 86400));
        sort($old);
        sort($houses);
        self::assertSame($houses, $old, 'alle eigenen Häuser bleiben; die übrigen alten Snapshots (Beispiel davor, vor dem Leeren) altern wie gewohnt');

        // Löschen von Hand geht weiter, und Einspielen bringt das eigene Haus zurück
        $restore = $this->call('POST', '/api/backup/snapshots/' . rawurlencode($kept) . '/restore');
        self::assertSame(200, $restore['status'], $restore['body']);
        self::assertCount(1, (array)json_decode((string)file_get_contents($this->dataDir . '/strom/readings.json'), true));
        self::assertSame(200, $this->call('DELETE', '/api/backup/snapshots/' . rawurlencode($kept))['status']);
        self::assertArrayNotHasKey($kept, $this->snapshots());
    }

    public function testCompletelyEmptyInsideTheSampleKeepsItToo(): void
    {
        $this->startServer(['language' => 'de']);
        $this->own();
        $pre = $this->load();
        $wrong = $this->call('POST', '/api/household/reset', ['mode' => 'empty', 'confirm' => '-']);
        self::assertSame(422, $wrong['status'], $wrong['body']);
        $word = (string)(json_decode($wrong['body'], true)['detail']['word'] ?? '');
        $r = $this->call('POST', '/api/household/reset', ['mode' => 'empty', 'confirm' => $word]);
        self::assertSame(200, $r['status'], $r['body']);
        self::assertSame('own_house', $this->snapshots()[BackupService::OWN_HOUSE_PREFIX . substr($pre, strlen('pre-demo-'))]['reason'] ?? null);
    }

    public function testWithoutAnOwnHouseOrOnTheWayBackNothingIsRenamed(): void
    {
        // leeres Haus unter dem Beispiel: der Rückweg ist kein eigenes Haus
        $this->startServer(['language' => 'de']);
        $pre = $this->load();
        self::assertSame(200, $this->call('POST', '/api/demo/leave', ['to' => 'empty'])['status']);
        self::assertSame('demo', $this->snapshots()[$pre]['reason'] ?? null);
        self::assertSame([], array_filter($this->snapshots(), fn($s) => $s['reason'] === 'own_house'));

        // eigenes Haus, Weg „zum Stand davor“: der Snapshot bleibt, wie er heißt
        $this->own();
        $pre2 = $this->load();
        self::assertSame(200, $this->call('POST', '/api/demo/leave', ['to' => 'before'])['status']);
        self::assertSame('demo', $this->snapshots()[$pre2]['reason'] ?? null);
        self::assertSame([], array_filter($this->snapshots(), fn($s) => $s['reason'] === 'own_house'));
    }

    public function testTheReasonHasALabelInEveryLanguage(): void
    {
        foreach (['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'] as $lang) {
            $cat = json_decode((string)file_get_contents(dirname(__DIR__, 3) . "/public/locales/$lang.json"), true);
            self::assertNotSame('', (string)($cat['settings']['backup']['reason']['own_house'] ?? ''), $lang);
        }
        self::assertSame('own_house', BackupService::reasonOf('own-house-2026-12-09_101010.json'));
    }
}
