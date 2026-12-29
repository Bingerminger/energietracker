<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Config\Utilities;
use Energietracker\Services\DemoService;
use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.14.0 (Onboarding O1, Baustein 5) — den Beispielhaushalt markieren und verlassen (Befund 28.11.2026: Wer die
 * Beispieldaten geladen hatte, kam nicht zu einem leeren Haus).
 *  - `POST /api/demo/import` merkt sich {persona, loaded_at, snapshot}: lesend in `GET /api/settings`
 *    (`demo_household`), in `GET /api/demo/status` (`household`) und für die KI in `get_overview`;
 *  - `POST /api/demo/leave {to: before}` spielt den Stand davor ein, `{to: empty}` leert wie „Neu anfangen“;
 *  - fehlt der Snapshot: 409 mit Hinweis auf `empty`; ohne Markierung: 409.
 * Dazu der Ablauf U2/U9 des Konzepts: Beispiel laden → verlassen „vorher“ → Stand wie davor; Beispiel → „leer“ →
 * leeres Haus ohne Zähler; dann Strom, Wasser, Pellets einrichten → drei Zähler (zwei mit Ständen, ein Tank).
 */
#[CoversNothing]
final class DemoLeaveTest extends HttpServerTestCase
{
    protected bool $defaultMeters = false;

    /** @return array{status:int, body:string, data:mixed, code:?string, detail:mixed} */
    private function call(string $method, string $path, mixed $payload = null, array $headers = []): array
    {
        $r = $this->request($method, $path, array_merge(['Content-Type: application/json', "Origin: {$this->base}", 'X-ET-Language: de'], $headers),
            $payload === null ? null : json_encode($payload));
        $j = json_decode($r['body'], true);
        return ['status' => $r['status'], 'body' => $r['body'], 'data' => $j['data'] ?? null, 'code' => $j['code'] ?? null, 'detail' => $j['detail'] ?? null];
    }

    private function file(string $rel): mixed
    {
        return json_decode((string)@file_get_contents($this->dataDir . '/' . $rel), true);
    }

    /** @return array<string,mixed> alle Töpfe je Verbrauchsart, wie sie in den Dateien stehen */
    private function household(): array
    {
        $out = [];
        foreach (Utilities::keys() as $u) {
            // ein Topf ohne Datei ist leer (das Einspielen eines Snapshots legt jede Datei an)
            foreach (['meters', 'readings', 'contracts', 'deliveries'] as $pot) $out["$u/$pot"] = $this->file("$u/$pot.json") ?? [];
        }
        return $out;
    }

    /** Ein eigener kleiner Haushalt: Strom mit zwei Ständen. */
    private function own(): void
    {
        $setup = $this->call('POST', '/api/household/setup', ['utilities' => ['strom']]);
        self::assertSame(200, $setup['status'], $setup['body']);
        $id = (string)$setup['data']['created'][0]['id'];
        foreach (['2025-01-01' => 1000, '2025-03-01' => 1450] as $d => $c) {
            self::assertSame(201, $this->call('POST', '/api/utility/strom/readings', ['meter_id' => $id, 'date' => $d, 'counter' => $c])['status']);
        }
        $this->call('PATCH', '/api/settings', ['setup_pending' => false, 'wohnflaeche_m2' => 77]);
    }

    private function load(string $persona, bool $force = true): array
    {
        $r = $this->call('POST', '/api/demo/import', ['force' => $force, 'persona' => $persona]);
        self::assertSame(200, $r['status'], substr($r['body'], 0, 400));
        return $r;
    }

    public function testImportMarksTheHouseholdReadOnlyAndEditingKeepsTheMark(): void
    {
        $this->startServer(['language' => 'de']);
        self::assertNull($this->json('GET', '/api/settings')['demo_household'], 'ohne Beispiel: null');
        self::assertNull($this->json('GET', '/api/demo/status')['household']);
        $this->own();
        $imp = $this->load('mieterin');
        $snap = (string)$imp['data']['snapshot'];
        self::assertStringStartsWith(DemoService::SNAPSHOT_PREFIX, $snap);
        self::assertSame($snap, $imp['data']['auto_snapshot_before_restore'], 'der Rückweg ist der Snapshot dieses Einspielens');
        self::assertFileExists($this->dataDir . '/backups/' . $snap);
        $reasons = array_column($this->call('GET', '/api/backup/snapshots')['data'], 'reason', 'name');
        self::assertSame('demo', $reasons[$snap] ?? null, 'Anlass demo');

        $mark = $this->json('GET', '/api/settings')['demo_household'];
        self::assertSame(['mieterin', $snap], [$mark['persona'] ?? null, $mark['snapshot'] ?? null]);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T/', (string)$mark['loaded_at']);
        $status = $this->json('GET', '/api/demo/status')['household'];
        self::assertSame(['mieterin', $snap, true], [$status['persona'], $status['snapshot'], $status['snapshot_available']]);

        // lesend: PATCH ändert die Markierung nicht
        $p = $this->call('PATCH', '/api/settings', ['demo_household' => null, 'wohnflaeche_m2' => 60]);
        self::assertSame(200, $p['status'], $p['body']);
        self::assertContains('demo_household', $p['data']['ignored_keys'] ?? []);
        self::assertSame($mark, $this->json('GET', '/api/settings')['demo_household'], 'Markierung bleibt');
        // den Beispielhaushalt bearbeiten: Markierung bleibt
        $m = $this->json('GET', '/api/utility/strom/meters')[0]['id'];
        self::assertSame(201, $this->call('POST', '/api/utility/strom/readings', ['meter_id' => $m, 'date' => $this->appToday(), 'counter' => 99999])['status']);
        self::assertSame($mark, $this->json('GET', '/api/settings')['demo_household']);

        // Wechsel zu einem anderen Beispiel: der Rückweg bleibt der Stand vor dem ersten
        $again = $this->load('eigenheim-klassisch');
        self::assertSame($snap, $again['data']['snapshot']);
        self::assertNotSame($snap, $again['data']['auto_snapshot_before_restore'], 'das zweite Einspielen sichert trotzdem');
        self::assertSame(['eigenheim-klassisch', $snap], [$this->json('GET', '/api/settings')['demo_household']['persona'], $this->json('GET', '/api/settings')['demo_household']['snapshot']]);
    }

    public function testLeaveBeforeBringsBackTheStateBefore(): void
    {
        $this->startServer(['language' => 'de']);
        $this->own();
        $before = $this->household();
        $settingsBefore = $this->json('GET', '/api/settings');
        $imp = $this->load('eigenheim-modern');
        self::assertNotSame($before, $this->household(), 'Vorbedingung: das Beispiel ersetzt den Haushalt');
        $this->call('PATCH', '/api/settings', ['ui_level' => 'beginner', 'language' => 'fr', 'ui_tech' => true]);

        $r = $this->call('POST', '/api/demo/leave', ['to' => 'before']);
        self::assertSame(200, $r['status'], $r['body']);
        self::assertSame(['before', $imp['data']['snapshot']], [$r['data']['to'], $r['data']['restored']]);
        self::assertStringStartsWith('pre-restore-', (string)$r['data']['snapshot'], 'vorher ein Snapshot des Beispiels');
        self::assertSame($before, $this->household(), 'Stand wie davor');
        $s = $this->json('GET', '/api/settings');
        self::assertNull($s['demo_household'], 'Markierung weg');
        self::assertSame(77, $s['wohnflaeche_m2'], 'die eigenen Angaben sind zurück');
        self::assertSame('beginner', $s['ui_level'], 'die eigene Nutzungsstufe von jetzt bleibt');
        self::assertTrue($s['ui_tech'], 'v3.15.0 (#104) — ebenso „Technik und Anbindungen zeigen“');
        self::assertSame(['fr', 'de'], [$s['language'], $settingsBefore['language']], 'die Sprache von jetzt bleibt (wie beim Einspielen)');
        self::assertNull($this->json('GET', '/api/demo/status')['household']);
        $again = $this->call('POST', '/api/demo/leave', ['to' => 'before']);
        self::assertSame([409, 'errors.demo.notLoaded'], [$again['status'], $again['code']], 'ohne Markierung');
    }

    /**
     * v3.14.0 — „Leer anfangen“ beim Verlassen behält die eigenen Verbindungen (KI, evcc, Benachrichtigungen,
     * Texterkennung), wie der Dialog unter „Das bleibt“ sagt. Das Beispiel bringt eigene Einstellungen mit; die eigenen
     * stehen im Stand davor (Snapshot der Markierung) und kommen von dort. Sprache und Stufe von jetzt bleiben.
     */
    public function testLeaveEmptyKeepsTheOwnConnections(): void
    {
        $this->startServer(['language' => 'de']);
        $this->own();
        $own = ['mcp_enabled' => true, 'evcc_endpoint' => 'http://192.168.178.20:7070', 'ocr_endpoint' => 'http://192.168.178.30:11434',
            'ha_notify_enabled' => true, 'ha_notify_url' => 'http://192.168.178.40:8123', 'update_check' => false];
        $p = $this->call('PATCH', '/api/settings', $own);
        self::assertSame(200, $p['status'], $p['body']);
        $this->load('mieterin');
        $inDemo = $this->json('GET', '/api/settings');
        self::assertNotSame($own, array_intersect_key($inDemo, $own), 'Vorbedingung: das Beispiel bringt eigene Einstellungen mit');
        $this->call('PATCH', '/api/settings', ['ui_level' => 'expert', 'language' => 'fr', 'ui_tech' => false]);

        $r = $this->call('POST', '/api/demo/leave', ['to' => 'empty']);
        self::assertSame(200, $r['status'], $r['body']);
        $s = $this->json('GET', '/api/settings');
        $stored = (array)$this->file('settings.json');
        ksort($own);
        $kept = array_intersect_key($stored, $own);
        ksort($kept);
        self::assertSame($own, $kept, 'die eigenen Verbindungen sind da');
        self::assertSame(['fr', 'expert', false], [$s['language'], $s['ui_level'], $s['ui_tech']], 'Sprache, Stufe und Technik (v3.15.0) von jetzt');
        self::assertNull($s['demo_household']);
        self::assertSame(['strom/meters' => []], array_intersect_key($this->household(), ['strom/meters' => 1]), 'leer');
        self::assertArrayNotHasKey('wohnflaeche_m2', $stored, 'die Angaben zum Haushalt gehen (77 von vorher, 100 vom Beispiel)');
    }

    /** Eigenes Haus mit Strom unter `sensor.strom_haus` und Token für Home Assistant. @return array{string, \Closure} Zähler, Push */
    private function ownWithHomeAssistant(): array
    {
        $this->own();
        $id = (string)$this->file('strom/meters.json')[0]['id'];
        self::assertSame(200, $this->call('PATCH', "/api/utility/strom/meters/$id", ['external_id' => 'sensor.strom_haus'])['status']);
        $token = (string)($this->call('POST', '/api/auth/token')['data']['token'] ?? '');
        self::assertNotSame('', $token, 'Token für Home Assistant');
        $push = fn(array $body): array => $this->call('POST', '/api/ingest', $body, ["Authorization: Bearer $token"]);
        return [$id, $push];
    }

    /**
     * v3.14.0 — die Anleitung Home Assistant sagt in Schritt 4, wo man den Push von Hand prüft, was mit einem Stand
     * geschieht, der ankommt, solange ein Beispielhaushalt geladen ist: Antwort und Status, wie dieser Server sie gibt,
     * und die beiden Wege beim Verlassen mit den Namen der App (was sie mit den Ständen tun, prüfen die Tests daneben:
     * „Zum Stand davor“ trägt sie ein, „Leer anfangen“ nicht), dazu der Verweis auf die API-Referenz.
     */
    public function testTheHomeAssistantGuideSaysWhatHappensToReadingsDuringTheSample(): void
    {
        $this->startServer(['language' => 'de']);
        [, $push] = $this->ownWithHomeAssistant();
        $this->load('mieterin');
        $one = $push(['utility' => 'strom', 'meter' => 'sensor.strom_haus', 'value' => 1510.0, 'date' => '2025-03-11']);
        $root = dirname(__DIR__, 3);
        $wrong = [];
        foreach (['de' => ['docs/anleitungen/home-assistant.md', '## Schritt 4', '#beispielhaushalte-v320', 'und', '„', '“',
                           '%s → %s trägt die zurückgestellten Stände in dein Haus ein', '%s lässt sie gehen'],
                  'en' => ['docs/en/anleitungen/home-assistant.md', '## Step 4', '#example-households-v320', 'and', '“', '”',
                           '%s → %s enters the held readings in your home', '%s lets them go']]
                 as $lang => [$file, $head, $anchor, $and, $o, $c, $before, $empty]) {
            $md = (string)file_get_contents("$root/$file");
            $from = strpos($md, "\n$head");
            $to = $from === false ? false : strpos($md, "\n## ", $from + 1);
            $step = $from === false ? '' : substr($md, $from, $to === false ? null : $to - $from);
            $step = (string)preg_replace('/\s+/u', ' ', str_replace('**', '', (string)preg_replace('/^>\s?/m', '', $step)));
            preg_match('/`(\d{3})` ' . $and . ' `"status": "(\w+)"`/', $step, $m);
            if (($m[1] ?? null) !== (string)$one['status'] || ($m[2] ?? null) !== ($one['data']['status'] ?? null)) {
                $wrong[] = "$file: Antwort im Text „" . ($m[0] ?? '–') . "“, der Server antwortet {$one['status']} " . ($one['data']['status'] ?? '–');
            }
            $cat = json_decode((string)file_get_contents("$root/public/locales/$lang.json"), true);
            $name = fn(string $key): string => $o . array_reduce(explode('.', $key), fn($n, $p) => $n[$p] ?? null, $cat) . $c;
            foreach ([sprintf($before, $name('demoBanner.leave'), $name('demoBanner.to.before.title')), sprintf($empty, $name('demoBanner.to.empty.title')),
                      "](../referenz/api.md$anchor)"] as $want) {
                if (!str_contains($step, $want)) $wrong[] = "$file, $head: „{$want}“ fehlt";
            }
        }
        self::assertSame([], $wrong, "Anleitung Home Assistant, Stand im Beispielhaushalt:\n" . implode("\n", $wrong));
    }

    /**
     * v3.14.0 — Stände aus Home Assistant, die ankommen, solange ein Beispielhaushalt geladen ist, nimmt die App an und
     * stellt sie für das eigene Haus zurück (`202`, `status: held`, kein stilles 400). „Zum Stand davor“ übernimmt sie ins
     * eigene Haus, auch als Stapel und mit einem zweiten Beispiel dazwischen; nichts geht verloren. Ungültiges bleibt 400.
     */
    public function testReadingsFromHomeAssistantDuringTheSampleAreHeldAndComeHome(): void
    {
        $this->startServer(['language' => 'de']);
        [$id, $push] = $this->ownWithHomeAssistant();
        self::assertContains($push(['utility' => 'strom', 'meter' => 'sensor.strom_haus', 'value' => 1500.5, 'date' => '2025-03-10'])['status'], [200, 201]);
        $this->load('mieterin');
        $one = $push(['utility' => 'strom', 'meter' => 'sensor.strom_haus', 'value' => 1510.0, 'date' => '2025-03-11']);
        self::assertSame([202, 'held'], [$one['status'], $one['data']['status'] ?? null], 'angenommen und zurückgestellt: ' . $one['body']);
        $many = $push(['readings' => [['utility' => 'strom', 'meter' => 'sensor.strom_haus', 'value' => 1520.0, 'date' => '2025-03-12'],
            ['utility' => 'strom', 'meter' => 'sensor.strom_haus', 'value' => 'kaputt', 'date' => '2025-03-13']]]);
        self::assertSame(200, $many['status'], $many['body']);
        self::assertSame(['held', 'error'], array_column($many['data']['results'], 'status'), 'ein ungültiger Eintrag bleibt ein Fehler');
        self::assertSame(1, $many['data']['held'] ?? null);
        self::assertSame(2, $this->call('GET', '/api/demo/status')['data']['household']['held'] ?? null, 'zwei Stände warten');
        self::assertSame(2, $this->call('GET', '/api/settings')['data']['household_state']['held'] ?? null, 'der Hauszustand nennt sie');
        // Rundreise: Sicherung herunterladen und wieder einspielen, die wartenden Stände sind dabei
        $export = $this->request('GET', '/api/backup/export', ["Origin: {$this->base}"]);
        self::assertSame(200, $export['status']);
        $backup = (array)(json_decode($export['body'], true)['data'] ?? []);
        self::assertCount(2, (array)($backup['ingest_held'] ?? []), 'in der Sicherung');
        file_put_contents($this->dataDir . '/ingest_held.json', '[]');
        $imp = $this->request('POST', '/api/backup/import', ['Content-Type: application/json', "Origin: {$this->base}", 'X-ET-Language: de'], json_encode($backup));
        self::assertSame(200, $imp['status'], substr($imp['body'], 0, 300));
        self::assertEquals([1510, 1520], array_column(array_column((array)$this->file('ingest_held.json'), 'input'), 'value'), 'nach dem Einspielen wieder da');
        // ein anderer Beispielhaushalt dazwischen: die zurückgestellten Stände bleiben
        $this->load('etw-fernwaerme');
        // der Stand davor als Sicherung ohne den Topf (etwa von Hand bearbeitet): Das Einspielen ließe ihn unberührt
        $snap = $this->dataDir . '/backups/' . $this->json('GET', '/api/settings')['demo_household']['snapshot'];
        $payload = json_decode((string)file_get_contents($snap), true);
        unset($payload['ingest_held']);
        file_put_contents($snap, json_encode($payload));
        $r = $this->call('POST', '/api/demo/leave', ['to' => 'before']);
        self::assertSame(200, $r['status'], $r['body']);
        self::assertSame(['total' => 2, 'applied' => 2, 'failed' => 0], $r['data']['held'] ?? null);
        $mine = array_values(array_filter((array)$this->file('strom/readings.json'), fn($x) => ($x['meter_id'] ?? null) === $id));
        self::assertSame(['2025-01-01', '2025-03-01', '2025-03-10', '2025-03-11', '2025-03-12'], array_column($mine, 'date'), 'nichts verloren');
        self::assertSame([], $this->file('ingest_held.json') ?? [], 'nichts mehr zurückgestellt');
        // ohne Beispiel gilt der gewohnte Weg wieder
        self::assertContains($push(['utility' => 'strom', 'meter' => 'sensor.strom_haus', 'value' => 1530.0, 'date' => '2025-03-14'])['status'], [200, 201]);
    }

    /**
     * v3.14.0 — mehr zurückgestellte Stände, als ein Stapel des Ingest fasst (IngestService::BULK_MAX = 500; mit
     * Viertelstunden in rund zwei Tagen erreicht): „Zum Stand davor“ trägt sie in Stapeln ein, alle kommen an.
     * v3.15.0 (tf) — Die Anfrage dauerte hier rund 4 s (1200 Stände; seit v3.15.1 unter 1 s, #160, den Aufwand prüft
     * DemoLeaveEffortTest ohne Uhr). Die Grenze des Testservers (max_execution_time 12 s)
     * zählt unter macOS die Uhr, nicht die Rechenzeit: Unter Last (Zeitreise mit Last 28) brach PHP ab, die Antwort war
     * „Interner Fehler“ (500); mit einer Grenze von 3 s kommt dieselbe Antwort nach 3 s. Für diesen Test mehr Zeit, die
     * Grenze bleibt unter der Wartezeit der Anfrage.
     */
    public function testMoreHeldReadingsThanOneBatchAllComeHome(): void
    {
        $this->serverIni = ['max_execution_time' => '40'];
        $this->requestTimeout = 60;
        $this->startServer(['language' => 'de']);
        [$id, $push] = $this->ownWithHomeAssistant();
        $this->load('mieterin');
        $all = [];
        for ($i = 0; $i < 1200; $i++) {
            $all[] = ['utility' => 'strom', 'meter' => 'sensor.strom_haus', 'value' => 100 + $i * 0.5, 'date' => date('Y-m-d', strtotime("2021-01-01 +$i days"))];
        }
        foreach (array_chunk($all, 400) as $chunk) {
            $r = $push(['readings' => $chunk]);
            self::assertSame([200, 400], [$r['status'], $r['data']['held'] ?? null], substr($r['body'], 0, 300));
        }
        $t0 = microtime(true);
        $r = $this->call('POST', '/api/demo/leave', ['to' => 'before']);
        $ms = (int)round((microtime(true) - $t0) * 1000);
        self::assertSame(200, $r['status'], $r['body']);
        self::assertSame(['total' => 1200, 'applied' => 1200, 'failed' => 0], $r['data']['held'] ?? null, "Verlassen in $ms ms");
        $mine = array_filter((array)$this->file('strom/readings.json'), fn($x) => ($x['meter_id'] ?? null) === $id);
        self::assertCount(1202, $mine, 'zwei eigene Stände und alle zurückgestellten');
        self::assertSame([], $this->file('ingest_held.json') ?? []);
        fwrite(STDERR, "\n[Verlassen mit 1200 zurückgestellten Ständen: $ms ms]\n");
    }

    /**
     * v3.14.0 — ein Stand ohne Zeitstempel ersetzt den zurückgestellten desselben Zählers am selben Tag (wie der Ingest:
     * eine Ablesung je Tag), Stände mit Zeitstempel (Viertelstunden) bleiben alle. Über der Grenze (IngestHold::MAX) sagt
     * der Ingest es (409 `errors.ingest.heldFull`), statt still zu verwerfen; was schon wartet, bleibt.
     */
    public function testHeldReadingsOfTheSameDayReplaceAndTheLimitIsSaid(): void
    {
        $this->startServer(['language' => 'de']);
        [$id, $push] = $this->ownWithHomeAssistant();
        $this->load('mieterin');
        $day = ['utility' => 'strom', 'meter' => 'sensor.strom_haus', 'date' => '2025-03-11'];
        self::assertSame(202, $push($day + ['value' => 1510.0])['status']);
        self::assertSame(202, $push($day + ['value' => 1512.5])['status']);
        $held = (array)$this->file('ingest_held.json');
        self::assertSame([1512.5], array_column(array_column($held, 'input'), 'value'), 'derselbe Tag: der spätere Stand');
        foreach (['2025-03-11T10:00:00+01:00' => 1513.0, '2025-03-11T10:15:00+01:00' => 1513.2] as $ts => $v) {
            self::assertSame(202, $push(['utility' => 'strom', 'meter' => 'sensor.strom_haus', 'timestamp' => $ts, 'value' => $v])['status']);
        }
        self::assertCount(3, (array)$this->file('ingest_held.json'), 'Viertelstunden bleiben alle');
        // bis zur Grenze auffüllen (Viertelstunden), dann sagt es der Ingest
        $max = \Energietracker\Services\IngestHold::MAX;
        $rows = [];
        for ($i = 3; $i < $max; $i++) {
            $rows[] = ['utility' => 'strom', 'meter' => 'sensor.strom_haus', 'value' => 1514 + $i * 0.01,
                'timestamp' => date('Y-m-d\TH:i:sP', strtotime('2025-03-12T00:00:00+01:00') + $i * 900)];
        }
        foreach (array_chunk($rows, 500) as $chunk) self::assertSame(200, $push(['readings' => $chunk])['status']);
        self::assertCount($max, (array)$this->file('ingest_held.json'));
        $full = $push(['utility' => 'strom', 'meter' => 'sensor.strom_haus', 'value' => 9999.0, 'date' => '2025-12-31']);
        self::assertSame([409, 'errors.ingest.heldFull'], [$full['status'], $full['code']], $full['body']);
        self::assertCount($max, (array)$this->file('ingest_held.json'), 'was wartet, bleibt');
        self::assertNotContains($id, array_column((array)$this->file('strom/meters.json'), 'id'), 'Vorbedingung: das Beispiel ist geladen');
    }

    /**
     * v3.14.0 — „Leer anfangen“: dieselbe Regel wie für die übrigen eigenen Daten. Das leere Haus hat sie nicht (die
     * Zähler, zu denen sie gehören, sind nicht da), die Sicherung davor hält sie samt Beispiel; die Antwort nennt die Zahl.
     */
    public function testLeaveEmptyTreatsHeldReadingsLikeTheOtherOwnData(): void
    {
        $this->startServer(['language' => 'de']);
        [, $push] = $this->ownWithHomeAssistant();
        $this->load('mieterin');
        self::assertSame(202, $push(['utility' => 'strom', 'meter' => 'sensor.strom_haus', 'value' => 1510.0, 'date' => '2025-03-11'])['status']);
        $r = $this->call('POST', '/api/demo/leave', ['to' => 'empty']);
        self::assertSame(200, $r['status'], $r['body']);
        self::assertSame(['total' => 1, 'applied' => 0, 'failed' => 0], $r['data']['held'] ?? null);
        self::assertSame([], $this->file('ingest_held.json') ?? []);
        $snap = json_decode((string)file_get_contents($this->dataDir . '/backups/' . $r['data']['snapshot']), true);
        self::assertCount(1, $snap['ingest_held'] ?? [], 'in der Sicherung davor');
    }

    /**
     * v3.14.0 — „Zähler und Verträge behalten, Werte löschen“ gibt es im Beispielhaushalt nicht: Das Haus bliebe ein
     * Beispiel, und danach erfasste eigene Stände gingen beim „Verlassen → Zum Stand davor“ verloren. Der Weg zum eigenen
     * Haus ist „Verlassen“. Die API weist ab (`409` `errors.household.sampleKeep`, vor dem Wort, ohne Sicherung, nichts
     * geändert); „Ganz leer“ geht weiter.
     */
    public function testKeepValuesIsRefusedWhileASampleIsLoaded(): void
    {
        $this->startServer(['language' => 'de']);
        $this->own();
        $this->load('mieterin');
        $before = $this->household();
        $snaps = glob($this->dataDir . '/backups/pre-reset-*') ?: [];
        foreach (['NEU', 'falsch'] as $word) {
            $r = $this->call('POST', '/api/household/reset', ['mode' => 'keep_structure', 'confirm' => $word]);
            self::assertSame([409, 'errors.household.sampleKeep'], [$r['status'], $r['code']], $r['body']);
        }
        self::assertSame($before, $this->household(), 'nichts geändert');
        self::assertSame($snaps, glob($this->dataDir . '/backups/pre-reset-*') ?: [], 'keine Sicherung');
        self::assertSame('mieterin', $this->json('GET', '/api/settings')['demo_household']['persona'] ?? null);
        self::assertSame(200, $this->call('POST', '/api/household/reset', ['mode' => 'empty', 'confirm' => 'NEU'])['status'], 'Ganz leer geht');
        self::assertNull($this->json('GET', '/api/settings')['demo_household']);
    }

    public function testAMissingSnapshotIs409WithTheWayToEmpty(): void
    {
        $this->startServer(['language' => 'de']);
        $this->own();
        $imp = $this->load('mieterin');
        $snap = (string)$imp['data']['snapshot'];
        self::assertSame(200, $this->call('DELETE', '/api/backup/snapshots/' . $snap)['status']);
        self::assertFalse($this->json('GET', '/api/demo/status')['household']['snapshot_available']);
        // v3.14.0 — ohne Rückweg liegt das eigene Haus in keiner Sicherung mehr: „Leer anfangen“ lässt es nicht zurück
        $hh = (array)$this->json('GET', '/api/demo/status')['household'];
        self::assertSame([false, true, null], [$hh['own_house'] ?? null, array_key_exists('backup', $hh), $hh['backup'] ?? null],
            'kein eigenes Haus zu nennen, keine Sicherung');
        $demo = $this->household();
        $r = $this->call('POST', '/api/demo/leave', ['to' => 'before']);
        self::assertSame([409, 'errors.demo.snapshotMissing'], [$r['status'], $r['code']], $r['body']);
        self::assertSame(['alternative' => 'empty', 'snapshot' => $snap], $r['detail']);
        self::assertStringContainsString($snap, json_decode($r['body'], true)['error'] ?? '');
        self::assertSame($demo, $this->household(), 'nichts geändert');
        self::assertNotNull($this->json('GET', '/api/settings')['demo_household'], 'die Markierung bleibt');
        foreach ([null, 'vorher', ['before']] as $bad) {
            $x = $this->call('POST', '/api/demo/leave', ['to' => $bad]);
            self::assertSame([400, 'errors.demo.leaveTargetInvalid'], [$x['status'], $x['code']], json_encode($bad));
        }
        // der andere Weg geht
        $e = $this->call('POST', '/api/demo/leave', ['to' => 'empty']);
        self::assertSame(200, $e['status'], $e['body']);
        self::assertStringStartsWith('pre-reset-', (string)$e['data']['snapshot']);
        self::assertSame($e['data']['snapshot'], $e['data']['backup']['name'] ?? null, 'die Meldung zeigt auf die Sicherung davor');
        self::assertNull($this->json('GET', '/api/settings')['demo_household']);
    }

    public function testOnlyAdminsLeave(): void
    {
        $this->startServer(['language' => 'de']);
        $this->load('mieterin', false);
        $login = $this->request('POST', '/api/session/password', ['Content-Type: application/json'], json_encode(['password' => 'geheim-123']));
        preg_match('/et_session=([^;]+)/', $login['headers']['set-cookie'] ?? '', $m);
        $admin = ['Cookie: et_session=' . ($m[1] ?? '')];
        $this->call('POST', '/api/users', ['name' => 'Anna', 'password' => 'annas-passwort', 'role' => 'member'], $admin);
        $ml = $this->request('POST', '/api/session', ['Content-Type: application/json'], json_encode(['name' => 'Anna', 'password' => 'annas-passwort']));
        preg_match('/et_session=([^;]+)/', $ml['headers']['set-cookie'] ?? '', $mm);
        $r = $this->call('POST', '/api/demo/leave', ['to' => 'empty'], ['Cookie: et_session=' . ($mm[1] ?? '')]);
        self::assertSame([403, 'errors.auth.adminOnly'], [$r['status'], $r['code']]);
        self::assertNotSame([], $this->file('strom/meters.json'), 'nichts geleert');
        $foreign = $this->request('POST', '/api/demo/leave', ['Content-Type: application/json', 'Origin: https://boese.example', 'Sec-Fetch-Site: cross-site'],
            json_encode(['to' => 'empty']));
        self::assertSame(403, $foreign['status'], 'fremde Seite');
    }

    /**
     * v3.14.0 (O2+O3) — vom Startbildschirm zum Beispielhaushalt und zurück: Der Startbildschirm kommt von selbst, solange
     * `setup_pending` gilt und das Haus leer ist (setup-wizard.js maybeStartSetup). Der Assistent speichert vor dem
     * Einspielen nur Sprache und Stufe (beforeImport); „Verlassen → zum Stand davor“ bringt genau diesen Stand zurück:
     * leeres Haus, Einrichtung offen — also wieder der Startbildschirm, nicht eine leere Übersicht.
     */
    public function testFromTheStartScreenToTheExampleAndBackTheStartScreenComesAgain(): void
    {
        $this->startServer(['language' => 'de']);
        $s = $this->json('GET', '/api/settings');
        self::assertTrue($s['setup_pending'], 'Vorbedingung: Erststart, die Einrichtung ist offen');
        self::assertTrue($this->json('GET', '/api/demo/status')['is_empty'], 'Vorbedingung: leeres Haus (Startbildschirm)');
        // wie der Assistent vor dem Einspielen (Stufe des Haushalts)
        self::assertSame(200, $this->call('PATCH', '/api/settings', ['ui_level' => 'beginner'])['status']);
        $imp = $this->load('mieterin', false);
        self::assertIsString($imp['data']['snapshot'], 'der Rückweg ist gemerkt');
        $s = $this->json('GET', '/api/settings');
        self::assertSame(['mieterin', false], [$s['demo_household']['persona'] ?? null, $s['setup_pending']], 'markiert, Einrichtung fertig: Banner statt Startbildschirm');
        self::assertFalse($this->json('GET', '/api/demo/status')['is_empty']);

        $r = $this->call('POST', '/api/demo/leave', ['to' => 'before']);
        self::assertSame(200, $r['status'], $r['body']);
        $s = $this->json('GET', '/api/settings');
        self::assertNull($s['demo_household'], 'keine Markierung: kein Banner');
        self::assertTrue($s['setup_pending'], 'die Einrichtung ist wieder offen');
        self::assertTrue($this->json('GET', '/api/demo/status')['is_empty'], 'leeres Haus: der Startbildschirm kommt wieder');
        self::assertSame('beginner', $s['ui_level'], 'die Stufe von jetzt bleibt');
        foreach (Utilities::keys() as $u) self::assertSame([], $this->json('GET', "/api/utility/$u/meters"), "$u ohne Zähler");
    }

    /** Der Ablauf U2/U9: ansehen, zurück; ansehen, leer, einrichten. */
    public function testScenarioLookThenGoBackThenStartEmptyAndSetUp(): void
    {
        $this->startServer(['language' => 'de']);
        $this->own();
        $own = $this->household();

        // U2: Beispiel ansehen, verlassen „vorher“ → Stand wie davor
        $this->load('showcase');
        self::assertSame(200, $this->call('POST', '/api/demo/leave', ['to' => 'before'])['status']);
        self::assertSame($own, $this->household(), 'U2: Stand wie davor');

        // U9: Beispiel, verlassen „leer“ → leeres Haus ohne Zähler, Einrichtung beginnt
        $this->load('eigenheim-klassisch');
        $empty = $this->call('POST', '/api/demo/leave', ['to' => 'empty']);
        self::assertSame(200, $empty['status'], $empty['body']);
        foreach (Utilities::keys() as $u) self::assertSame([], $this->json('GET', "/api/utility/$u/meters"), "U9: $u ohne Zähler");
        $s = $this->json('GET', '/api/settings');
        self::assertTrue($s['setup_pending'], 'U9: die Einrichtung beginnt');
        self::assertNull($s['demo_household']);
        self::assertTrue($this->json('GET', '/api/demo/status')['is_empty'], 'U9: leer');

        // dann einrichten: Strom, Wasser, Pellets → drei Zähler, zwei mit Ständen, ein Tank
        $setup = $this->call('POST', '/api/household/setup', ['utilities' => ['strom', 'wasser', 'pellets'],
            'tanks' => ['pellets' => ['capacity' => 6000, 'initial' => 1500]]]);
        self::assertSame(200, $setup['status'], $setup['body']);
        self::assertSame(['strom', 'wasser', 'pellets'], array_column($setup['data']['created'], 'utility'));
        $kinds = array_map(fn($m) => Utilities::isDelivery($m['utility']) ? 'tank' : 'cumulative', $setup['data']['created']);
        self::assertSame(['cumulative', 'cumulative', 'tank'], $kinds);
        self::assertSame([6000, 1500], [(int)$this->json('GET', '/api/utility/pellets/meters')[0]['capacity'], (int)$this->json('GET', '/api/utility/pellets/meters')[0]['initial_stock']]);
        self::assertSame(3, array_sum(array_map(fn($u) => count($this->json('GET', "/api/utility/$u/meters")), Utilities::keys())), 'genau drei Zähler im Haus');
        self::assertSame(['strom', 'wasser', 'pellets'], $this->json('GET', '/api/settings')['active_utilities']);
    }

    /** Inhalt einer Sicherung unter data/backups/ (Snapshot). @return array<string,mixed> */
    private function backupFile(string $name): array
    {
        return (array)json_decode((string)@file_get_contents($this->dataDir . '/backups/' . $name), true);
    }

    /** @param array<string,mixed> $b Angabe einer Sicherung {name, created_at, reason} */
    private static function assertBackupInfo(array $b, string $prefix, string $reason, string $msg): void
    {
        self::assertStringStartsWith($prefix, (string)($b['name'] ?? ''), $msg . ': ' . json_encode($b));
        self::assertSame($reason, $b['reason'] ?? null, $msg . ': Anlass wie unter Daten und Sicherung');
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/', (string)($b['created_at'] ?? ''), $msg . ': Zeitpunkt');
    }

    /**
     * v3.14.0 — Verlassen mit eigenem Haus unter dem Beispiel: Der Stand davor (Zustand des Hauses, ob eigene Daten darin
     * waren) steht in der Markierung, damit der Dialog „Leer anfangen“ das eigene Haus nennt (und nur dann). Beim Wechsel
     * des Beispiels bleibt die Angabe zum Stand vor dem ersten, wie der Rückweg. „Leer anfangen“ zeigt danach auf die
     * Sicherung, in der das eigene Haus liegt (der Stand vor dem Beispiel), nicht auf die des Beispiels; der Test öffnet sie.
     */
    public function testLeaveEmptyNamesTheOwnHouseAndPointsToTheBackupThatHoldsIt(): void
    {
        $this->startServer(['language' => 'de']);
        $this->own();
        $stateBefore = (string)$this->json('GET', '/api/settings')['household_state']['state'];
        self::assertContains($stateBefore, ['setup', 'ready'], 'Vorbedingung: eigenes Haus eingerichtet');
        $snap = (string)$this->load('mieterin')['data']['snapshot'];
        $hh = $this->json('GET', '/api/demo/status')['household'];
        self::assertSame(['state' => $stateBefore, 'data' => true], $hh['before'] ?? null, 'Stand davor: eigenes Haus mit Daten');
        self::assertTrue($hh['own_house'] ?? null, 'der Dialog nennt das eigene Haus');
        self::assertBackupInfo((array)($hh['backup'] ?? []), 'pre-demo-', 'demo', 'Sicherung des Rückwegs im Status');
        self::assertSame($snap, $hh['backup']['name']);
        self::assertSame($hh['before'], $this->json('GET', '/api/settings')['demo_household']['before'] ?? null, 'auch in den Einstellungen');
        // Wechsel des Beispiels: die Angabe bleibt beim Stand vor dem ersten
        $this->load('eigenheim-klassisch');
        self::assertSame(['state' => $stateBefore, 'data' => true], $this->json('GET', '/api/demo/status')['household']['before'] ?? null,
            'nach dem Wechsel: weiter das eigene Haus, nicht das erste Beispiel');

        $r = $this->call('POST', '/api/demo/leave', ['to' => 'empty']);
        self::assertSame(200, $r['status'], $r['body']);
        self::assertStringStartsWith('pre-reset-', (string)$r['data']['snapshot'], 'die Sicherung des Beispiels entsteht wie bisher');
        $b = (array)($r['data']['backup'] ?? []);
        // v3.15.0 (B-50) — dieselbe Sicherung, jetzt dauerhaft gehalten (`own-house-…`, Anlass `own_house`)
        self::assertBackupInfo($b, 'own-house-', 'own_house', 'die Meldung zeigt auf die Sicherung des eigenen Hauses');
        self::assertSame('own-house-' . substr($snap, strlen('pre-demo-')), $b['name']);
        $own = $this->backupFile((string)$b['name']);
        self::assertSame(77, $own['settings']['wohnflaeche_m2'] ?? null, 'darin die eigenen Angaben');
        self::assertSame([1000, 1450], array_map('intval', array_column((array)($own['utilities']['strom']['readings'] ?? []), 'counter')), 'darin die eigenen Stände');
        $sample = $this->backupFile((string)$r['data']['snapshot']);
        self::assertSame('eigenheim-klassisch', $sample['settings']['demo_household']['persona'] ?? null, 'die andere Sicherung hält das Beispiel');
    }

    /**
     * v3.14.0 — „Zum Stand davor“ bringt den Zustand zurück, den die Markierung als Stand davor nennt (der Dialog sagt danach,
     * was kommt): ein fertig eingerichtetes Haus ist danach wieder `ready` (die Übersicht, kein Assistent).
     */
    public function testBackToBeforeRestoresTheStateTheMarkerNames(): void
    {
        $this->startServer(['language' => 'de']);
        $this->own();
        $strom = (string)$this->json('GET', '/api/utility/strom/meters')[0]['id'];
        self::assertSame(201, $this->call('POST', '/api/utility/strom/contracts', ['meter_id' => $strom, 'provider' => 'Stadtwerk Musterstadt',
            'start' => '2025-01-01', 'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30]]])['status']);
        self::assertSame('ready', $this->json('GET', '/api/settings')['household_state']['state'], 'Vorbedingung: eingerichtet, Grundlagen fertig');
        $this->load('mieterin');
        self::assertSame(['state' => 'ready', 'data' => true], $this->json('GET', '/api/demo/status')['household']['before'] ?? null);
        self::assertSame(200, $this->call('POST', '/api/demo/leave', ['to' => 'before'])['status']);
        self::assertSame('ready', $this->json('GET', '/api/settings')['household_state']['state'], 'danach wieder eingerichtet, wie der Dialog sagt');
    }

    /**
     * v3.14.0 — Beispiel beim Erststart geladen (leeres Haus davor): kein eigenes Haus, das gehen könnte. „Leer anfangen“
     * zeigt danach auf die Sicherung davor (das Beispiel), „Zum Stand davor“ auf die Sicherung des Beispiels; beide mit
     * Anlass und Zeitpunkt, wie die Liste unter Daten und Sicherung sie nennt.
     */
    public function testLeaveAfterTheFirstStartHasNoOwnHouseAndNamesTheSafetyBackup(): void
    {
        $this->startServer(['language' => 'de']);
        $this->load('mieterin', false);
        self::assertSame(['state' => 'new', 'data' => false], $this->json('GET', '/api/demo/status')['household']['before'] ?? null,
            'Stand davor: neues, leeres Haus');
        self::assertFalse($this->json('GET', '/api/demo/status')['household']['own_house'] ?? null, 'kein eigenes Haus zu nennen');
        $r = $this->call('POST', '/api/demo/leave', ['to' => 'empty']);
        self::assertSame(200, $r['status'], $r['body']);
        $b = (array)($r['data']['backup'] ?? []);
        self::assertBackupInfo($b, 'pre-reset-', 'reset', 'ohne eigenes Haus: die Sicherung davor');
        self::assertSame($r['data']['snapshot'], $b['name']);

        $this->load('mieterin', false);
        $back = $this->call('POST', '/api/demo/leave', ['to' => 'before']);
        self::assertSame(200, $back['status'], $back['body']);
        self::assertBackupInfo((array)($back['data']['backup'] ?? []), 'pre-restore-', 'restore', 'zum Stand davor: die Sicherung des Beispiels');
        self::assertSame($back['data']['snapshot'], $back['data']['backup']['name']);
    }
}
