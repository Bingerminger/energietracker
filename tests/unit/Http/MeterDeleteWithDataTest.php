<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Services\HouseholdService;
use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.14.0 (Onboarding O1, Baustein 4, Bruchstelle 2) — einen Zähler samt Daten löschen. Bis v3.13 musste man jede
 * Ablesung und jeden Vertrag einzeln löschen, bevor der Zähler ging („Der Zähler hat noch Ablesungen …“).
 *  - `GET …/meters/{id}/dependents` zählt, was daran hängt;
 *  - `DELETE …/meters/{id}?with_data=1` löscht es mit, nach einem Snapshot (Anlass `delete`), nur an diesem Zähler;
 *  - ein Elternzähler mit Unterzählern bleibt gesperrt (dieselbe Meldung wie ohne `with_data`), ohne Snapshot;
 *  - ohne `with_data` bleibt alles wie bisher.
 */
#[CoversNothing]
final class MeterDeleteWithDataTest extends HttpServerTestCase
{
    protected bool $defaultMeters = false;

    /** @return array{status:int, body:string, data:mixed, code:?string} */
    private function call(string $method, string $path, mixed $payload = null, array $headers = []): array
    {
        $r = $this->request($method, $path, array_merge(['Content-Type: application/json', "Origin: {$this->base}", 'X-ET-Language: de'], $headers),
            $payload === null ? null : json_encode($payload));
        $j = json_decode($r['body'], true);
        return ['status' => $r['status'], 'body' => $r['body'], 'data' => $j['data'] ?? null, 'code' => $j['code'] ?? null];
    }

    private function file(string $rel): mixed
    {
        return json_decode((string)@file_get_contents($this->dataDir . '/' . $rel), true);
    }

    /** @return list<string> */
    private function snapshots(string $prefix): array
    {
        return array_values(array_filter(array_map('basename', glob($this->dataDir . '/backups/*.json') ?: []), fn($n) => str_starts_with($n, $prefix)));
    }

    /** Zwei Stromzähler mit Ablesungen, Vertrag und Rechnung, dazu Reihe, Ladevorgang und Beleg am ersten. @return array{string,string,string} */
    private function household(): array
    {
        $setup = $this->call('POST', '/api/household/setup', ['utilities' => ['strom']]);
        self::assertSame(200, $setup['status'], $setup['body']);
        $a = (string)$setup['data']['created'][0]['id'];
        $b = (string)$this->call('POST', '/api/utility/strom/meters', ['name' => 'Wallbox'])['data']['id'];
        foreach ([$a, $b] as $m) {
            foreach (['2025-01-01' => 100, '2025-02-01' => 300] as $d => $c) {
                self::assertSame(201, $this->call('POST', '/api/utility/strom/readings', ['meter_id' => $m, 'date' => $d, 'counter' => $c])['status']);
            }
        }
        $contract = $this->call('POST', '/api/utility/strom/contracts', ['meter_id' => $a, 'provider' => 'Versorger A', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30]]]);
        self::assertSame(201, $contract['status'], $contract['body']);
        $bill = $this->call('POST', '/api/utility/strom/bills', ['meter_id' => $a, 'contract_id' => $contract['data']['id'],
            'period_from' => '2025-01-01', 'period_to' => '2025-01-31', 'invoice' => ['energy_kwh' => 200, 'amount_eur' => 60]]);
        self::assertSame(201, $bill['status'], $bill['body']);
        file_put_contents($this->dataDir . '/ev_sessions.json', json_encode([['id' => 'ev_1', 'meter_id' => $a, 'date' => '2025-01-10', 'charged_kwh' => 20],
            ['id' => 'ev_2', 'meter_id' => $b, 'date' => '2025-01-11', 'charged_kwh' => 10]]));
        @mkdir($this->dataDir . '/intervals');
        file_put_contents($this->dataDir . '/intervals.json', json_encode(['series' => [
            ['id' => "e-strom-$a-2025", 'kind' => 'energy', 'utility' => 'strom', 'meter_id' => $a, 'unit' => 'kWh', 'year' => 2025],
            ['id' => "e-strom-$b-2025", 'kind' => 'energy', 'utility' => 'strom', 'meter_id' => $b, 'unit' => 'kWh', 'year' => 2025],
        ], 'samples' => ["strom/$a" => ['ts' => 1, 'counter' => 1.0], "strom/$b" => ['ts' => 1, 'counter' => 2.0]]]));
        file_put_contents($this->dataDir . "/intervals/e-strom-$a-2025.json", json_encode(['values' => [0.1]]));
        file_put_contents($this->dataDir . "/intervals/e-strom-$b-2025.json", json_encode(['values' => [0.2]]));
        $readingA = $this->file('strom/readings.json')[0]['id'];
        file_put_contents($this->dataDir . '/attachments.json', json_encode([
            ['id' => 'att_00000000000001', 'kind' => 'reading_photo', 'mime' => 'image/png', 'ref' => ['type' => 'reading', 'utility' => 'strom', 'id' => $readingA]]]));
        return [$a, $b, (string)$contract['data']['id']];
    }

    public function testDependentsCountWhatHangsOnTheMeter(): void
    {
        $this->startServer(['language' => 'de']);
        [$a, $b] = $this->household();
        $d = $this->call('GET', "/api/utility/strom/meters/$a/dependents");
        self::assertSame(200, $d['status'], $d['body']);
        self::assertSame(['readings' => 2, 'deliveries' => 0, 'contracts' => 1, 'periods' => 0, 'bills' => 1, 'sub_meters' => 0,
            'interval_series' => 1, 'ev_sessions' => 1, 'feed_in_payouts' => 0], $d['data']['counts']);
        self::assertSame([6, true, true], [$d['data']['total'], $d['data']['blocked'], $d['data']['deletable_with_data']]);
        $empty = (string)$this->call('POST', '/api/utility/strom/meters', ['name' => 'Leer'])['data']['id'];
        self::assertFalse($this->call('GET', "/api/utility/strom/meters/$empty/dependents")['data']['blocked'], 'ohne Daten nicht gesperrt');
        self::assertSame(404, $this->call('GET', '/api/utility/strom/meters/m_strom_gibtsnicht/dependents')['status']);
        self::assertSame(400, $this->call('GET', "/api/utility/kohle/meters/$a/dependents")['status']);
    }

    public function testWithoutWithDataNothingChanges(): void
    {
        $this->startServer(['language' => 'de']);
        [$a] = $this->household();
        foreach (['', '?with_data=0', '?with_data=nein'] as $q) {
            $r = $this->call('DELETE', "/api/utility/strom/meters/$a$q");
            self::assertSame([400, 'errors.meter.hasReadings'], [$r['status'], $r['code']], $q . ' ' . $r['body']);
        }
        self::assertSame(400, $this->call('DELETE', "/api/utility/strom/meters/$a?with_data=vielleicht")['status'], 'unlesbarer Schalter');
        self::assertCount(4, $this->file('strom/readings.json'));
        self::assertSame([], $this->snapshots(HouseholdService::DELETE_PREFIX));
    }

    public function testWithDataTheMeterGoesWithItsDataAndOnlyItsData(): void
    {
        $this->startServer(['language' => 'de']);
        [$a, $b] = $this->household();
        $r = $this->call('DELETE', "/api/utility/strom/meters/$a?with_data=1");
        self::assertSame(200, $r['status'], $r['body']);
        self::assertTrue($r['data']['deleted']);
        self::assertSame(['readings' => 2, 'deliveries' => 0, 'contracts' => 1, 'periods' => 0, 'bills' => 1,
            'interval_series' => 1, 'ev_sessions' => 1, 'feed_in_payouts' => 0], $r['data']['removed']);
        $snap = (string)$r['data']['snapshot'];
        self::assertSame([$snap], $this->snapshots(HouseholdService::DELETE_PREFIX), 'ein Snapshot davor');
        self::assertSame('delete', array_column($this->call('GET', '/api/backup/snapshots')['data'], 'reason', 'name')[$snap] ?? null);
        $saved = json_decode((string)file_get_contents($this->dataDir . "/backups/$snap"), true);
        self::assertCount(4, $saved['utilities']['strom']['readings'], 'der Snapshot hält den Stand davor');

        self::assertSame([$b], array_column($this->file('strom/meters.json'), 'id'), 'nur der eine Zähler geht');
        self::assertSame([$b, $b], array_column($this->file('strom/readings.json'), 'meter_id'), 'die Ablesungen des anderen bleiben');
        self::assertSame([], $this->file('strom/contracts.json'));
        self::assertSame([], $this->file('strom/bills.json'));
        self::assertSame(['ev_2'], array_column($this->file('ev_sessions.json'), 'id'));
        $idx = $this->file('intervals.json');
        self::assertSame(["e-strom-$b-2025"], array_column($idx['series'], 'id'));
        self::assertSame(["strom/$b"], array_keys($idx['samples']));
        self::assertFileDoesNotExist($this->dataDir . "/intervals/e-strom-$a-2025.json");
        self::assertFileExists($this->dataDir . "/intervals/e-strom-$b-2025.json");
        self::assertNull($this->file('attachments.json')[0]['ref'], 'der Beleg der Ablesung ohne Verweis');
        self::assertSame(404, $this->call('DELETE', "/api/utility/strom/meters/$a?with_data=1")['status'], 'ein zweites Mal: weg');
    }

    /**
     * Mit `with_data` lässt sich jetzt ein Zähler löschen, auf den andere Datensätze zeigen (bis v3.13 sperrten seine
     * Ablesungen das Löschen): Abzugszähler eines Wasservertrags, Stromzähler der Wärmepumpe an einem Wärmezähler,
     * Stromzähler hinter der Einspeisung (Kaskade), Zähler eines Mietverhältnisses. v3.14.0 — die Abfrage vorher nennt
     * jeden Verweis, das Löschen nimmt sie mit (bis dahin blieben sie stehen und zeigten ins Leere; das Mietverhältnis
     * ließ sich danach nicht mehr speichern); die Lesewege rechnen ohne ihn weiter, ohne 500.
     */
    public function testReferencesFromOtherRecordsDoNotBreakAnyRead(): void
    {
        $this->startServer(['language' => 'de', 'active_utilities' => ['strom', 'wasser', 'waerme', 'pv_einspeisung']]);
        $mk = function (string $u, array $b): string {
            $r = $this->call('POST', "/api/utility/$u/meters", $b);
            self::assertSame(201, $r['status'], "$u: " . $r['body']);
            return (string)$r['data']['id'];
        };
        $main = $mk('wasser', ['name' => 'Haus']);
        $garden = $mk('wasser', ['name' => 'Garten']);
        $hp = $mk('strom', ['name' => 'Wärmepumpe', 'role' => 'heat_pump']);
        $front = $mk('strom', ['name' => 'Vorn']);
        $house = $mk('strom', ['name' => 'Haus', 'parent_meter_id' => $front]);   // die Kaskade braucht einen Zähler hinter einem anderen
        $heat = $mk('waerme', ['name' => 'Wärme', 'heat_pump_meter_ids' => [$hp]]);
        $feed = $mk('pv_einspeisung', ['name' => 'Einspeisung', 'cascade_meter_id' => $house]);
        self::assertNotSame('', $heat . $feed);
        foreach ([['wasser', $main], ['wasser', $garden], ['strom', $hp], ['strom', $front], ['strom', $house], ['waerme', $heat]] as [$u, $m]) {
            foreach (['2025-01-01' => 10, '2025-03-01' => 40, '2025-05-01' => 90] as $d => $c) {
                self::assertSame(201, $this->call('POST', "/api/utility/$u/readings", ['meter_id' => $m, 'date' => $d, 'counter' => $c])['status'], "$u $d");
            }
        }
        $c = $this->call('POST', '/api/utility/wasser/contracts', ['meter_id' => $main, 'provider' => 'Stadtwerk', 'start' => '2025-01-01',
            'trinkwasser' => ['working_prices' => [['from' => '2025-01-01', 'ct_per_m3' => 200]]],
            'schmutzwasser' => ['basis' => 'trinkwasser_minus_abzug', 'abzug_meter_ids' => [$garden], 'working_prices' => [['from' => '2025-01-01', 'ct_per_m3' => 250]]]]);
        self::assertSame(201, $c['status'], $c['body']);
        file_put_contents($this->dataDir . '/tenancies.json', json_encode([['id' => 'ten_1', 'start' => '2025-01-01',
            'meter_ids' => ['cold_water' => [$garden], 'heat' => [$heat]]]]));

        $kinds = fn(string $u, string $m): array => array_column((array)$this->call('GET', "/api/utility/$u/meters/$m/dependents")['data']['references'], 'kind');
        self::assertSame(['deduction', 'tenancy'], $kinds('wasser', $garden));
        self::assertSame(['heat_pump'], $kinds('strom', $hp));
        self::assertSame(['cascade'], $kinds('strom', $house));
        foreach ([['wasser', $garden], ['strom', $hp], ['strom', $house]] as [$u, $m]) {
            $r = $this->call('DELETE', "/api/utility/$u/meters/$m?with_data=1");
            self::assertSame(200, $r['status'], "$u $m: " . $r['body']);
        }
        // nichts zeigt mehr auf die gelöschten Zähler
        foreach (['wasser/contracts.json', 'waerme/meters.json', 'pv_einspeisung/meters.json', 'tenancies.json'] as $f) {
            $raw = (string)file_get_contents($this->dataDir . '/' . $f);
            foreach ([$garden, $hp, $house] as $gone) self::assertStringNotContainsString($gone, $raw, "$f → $gone");
        }
        self::assertSame('trinkwasser', $this->file('wasser/contracts.json')[0]['schmutzwasser']['basis']);
        self::assertSame(['cold_water' => [], 'heat' => [$heat]], $this->file('tenancies.json')[0]['meter_ids']);
        foreach (['/api/utility/wasser/consumption', "/api/utility/wasser/meters/$main/consumption", "/api/utility/wasser/meters/$main/contract-status",
                  "/api/utility/wasser/meters/$main/billing-periods", '/api/utility/waerme/consumption', "/api/utility/waerme/meters/$heat/consumption",
                  '/api/utility/pv_einspeisung/consumption', '/api/summary', '/api/todo', '/api/agenda', '/api/recommendations', '/api/heat-pump',
                  '/api/pv-summary', '/api/strom-saldo', '/api/tenancies', '/api/reports/yearly?year=2025', '/api/readings-overview', '/api/diagnostics'] as $path) {
            $r = $this->call('GET', $path);
            self::assertLessThan(500, $r['status'], "$path: " . substr($r['body'], 0, 300) . "\n" . $this->serverLogTail());
        }
    }

    /**
     * v3.14.0 — ein Zähler, auf den ein anderer verweist (hier der Gartenzähler im Wasservertrag des Hauptzählers): Die
     * Abfrage vorher nennt den Verweis mit seiner Folge, das Löschen nimmt ihn mit (kein Vertrag zeigt danach ins Leere),
     * und der Vertrag rechnet Schmutzwasser danach nach der Trinkwassermenge. Handrechnung mit erfundenen Werten:
     * Hauptzähler 100 → 160 m³ (60 m³), Garten 10 → 30 m³ (20 m³), Trinkwasser 2,00 €/m³, Schmutzwasser 2,50 €/m³.
     *   vorher:  60 · 2,00 + (60 − 20) · 2,50 = 120,00 + 100,00 = 220,00 €
     *   nachher: 60 · 2,00 + 60 · 2,50        = 120,00 + 150,00 = 270,00 €
     * Dasselbe gilt ohne Daten am Gartenzähler (Löschen ohne `with_data`): Der Verweis geht mit, die Abfrage nennt ihn.
     */
    public function testAReferencedMeterTakesItsReferencesAlongAndTheDialogNamesThem(): void
    {
        $this->referencedGardenMeter(true);
    }

    public function testWithoutDataTheReferenceGoesAlongToo(): void
    {
        $this->referencedGardenMeter(false);
    }

    private function referencedGardenMeter(bool $withData): void
    {
        {
            $this->startServer(['language' => 'de', 'active_utilities' => ['wasser']]);
            $main = (string)$this->call('POST', '/api/utility/wasser/meters', ['name' => 'Haus'])['data']['id'];
            $garden = (string)$this->call('POST', '/api/utility/wasser/meters', ['name' => 'Garten'])['data']['id'];
            $readings = [$main => ['2025-01-01' => 100, '2025-07-01' => 160]] + ($withData ? [$garden => ['2025-01-01' => 10, '2025-07-01' => 30]] : []);
            foreach ($readings as $m => $list) {
                foreach ($list as $d => $c) {
                    self::assertSame(201, $this->call('POST', '/api/utility/wasser/readings', ['meter_id' => $m, 'date' => $d, 'counter' => $c])['status']);
                }
            }
            $c = $this->call('POST', '/api/utility/wasser/contracts', ['meter_id' => $main, 'provider' => 'Stadtwerk Musterstadt', 'start' => '2025-01-01',
                'trinkwasser' => ['working_prices' => [['from' => '2025-01-01', 'ct_per_m3' => 200]]],
                'schmutzwasser' => ['basis' => 'trinkwasser_minus_abzug', 'abzug_meter_ids' => [$garden], 'working_prices' => [['from' => '2025-01-01', 'ct_per_m3' => 250]]]]);
            self::assertSame(201, $c['status'], $c['body']);
            // Kosten des Hauptzählers Januar bis Juni 2025 (Monatswerte der Verbrauchsansicht, ohne Grundpreis)
            $cost = function () use ($main): float {
                $sum = 0.0;
                foreach ((array)($this->call('GET', "/api/utility/wasser/meters/$main/consumption")['data']['monthly'] ?? []) as $row) {
                    if (is_array($row) && ($row['ym'] ?? '') >= '2025-01' && ($row['ym'] ?? '') <= '2025-06') $sum += (float)($row['cost'] ?? 0);
                }
                return round($sum, 2);
            };
            if ($withData) self::assertEqualsWithDelta(220.00, $cost(), 0.02, 'vorher: Schmutzwasser ohne die 20 m³ des Gartens');

            $deps = $this->call('GET', "/api/utility/wasser/meters/$garden/dependents")['data'];
            self::assertSame([['kind' => 'deduction', 'utility' => 'wasser', 'meter_id' => $main, 'meter' => 'Haus',
                'contract_id' => (string)$c['data']['id'], 'contract' => 'Stadtwerk Musterstadt', 'last' => true]], $deps['references'] ?? null,
                ($withData ? 'mit' : 'ohne') . ' Daten: ' . json_encode($deps));
            $r = $this->call('DELETE', "/api/utility/wasser/meters/$garden" . ($withData ? '?with_data=1' : ''));
            self::assertSame(200, $r['status'], $r['body']);

            $sw = $this->file('wasser/contracts.json')[0]['schmutzwasser'];
            self::assertSame(['trinkwasser', []], [$sw['basis'], $sw['abzug_meter_ids']], 'kein Verweis ins Leere: ' . json_encode($sw));
            self::assertStringNotContainsString($garden, (string)file_get_contents($this->dataDir . '/wasser/contracts.json'));
            if ($withData) self::assertEqualsWithDelta(270.00, $cost(), 0.02, 'nachher: Schmutzwasser nach der Trinkwassermenge');
        }
    }

    /**
     * v3.14.0 — die übrigen Verweise: ein eigener Abwasserzähler im Wasservertrag (danach Schmutzwasser nach der
     * Trinkwassermenge, kein Verweis ins Leere) und die Gruppe (genannt, solange andere Zähler bleiben; „der letzte“, wenn
     * keiner mehr bleibt).
     */
    public function testSeparateWasteWaterMeterAndGroupAreNamedAndResolved(): void
    {
        $this->startServer(['language' => 'de', 'active_utilities' => ['wasser', 'strom']]);
        $main = (string)$this->call('POST', '/api/utility/wasser/meters', ['name' => 'Haus'])['data']['id'];
        $sewer = (string)$this->call('POST', '/api/utility/wasser/meters', ['name' => 'Abwasser'])['data']['id'];
        $c = $this->call('POST', '/api/utility/wasser/contracts', ['meter_id' => $main, 'provider' => 'Stadtwerk Musterstadt', 'start' => '2025-01-01',
            'trinkwasser' => ['working_prices' => [['from' => '2025-01-01', 'ct_per_m3' => 200]]],
            'schmutzwasser' => ['basis' => 'separater_zaehler', 'separater_zaehler_meter_id' => $sewer, 'working_prices' => [['from' => '2025-01-01', 'ct_per_m3' => 250]]]]);
        self::assertSame(201, $c['status'], $c['body']);
        $refs = $this->call('GET', "/api/utility/wasser/meters/$sewer/dependents")['data']['references'];
        self::assertSame([['kind' => 'separate', 'utility' => 'wasser', 'meter_id' => $main, 'meter' => 'Haus', 'contract_id' => (string)$c['data']['id'],
            'contract' => 'Stadtwerk Musterstadt']], $refs);
        self::assertSame(200, $this->call('DELETE', "/api/utility/wasser/meters/$sewer")['status']);
        $sw = $this->file('wasser/contracts.json')[0]['schmutzwasser'];
        self::assertSame(['trinkwasser', null], [$sw['basis'], $sw['separater_zaehler_meter_id']], json_encode($sw));

        $a = (string)$this->call('POST', '/api/utility/strom/meters', ['name' => 'Oben'])['data']['id'];
        $b = (string)$this->call('POST', '/api/utility/strom/meters', ['name' => 'Unten'])['data']['id'];
        $g = $this->call('POST', '/api/utility/strom/meter-groups/merge', ['name' => 'Wohnung', 'meter_ids' => [$a, $b]]);
        self::assertContains($g['status'], [200, 201], $g['body']);
        $group = (string)($g['data']['group']['id'] ?? '');
        self::assertSame([['kind' => 'group', 'utility' => 'strom', 'group_id' => $group, 'group' => 'Wohnung', 'last' => false]],
            $this->call('GET', "/api/utility/strom/meters/$a/dependents")['data']['references']);
        self::assertSame(200, $this->call('DELETE', "/api/utility/strom/meters/$a")['status']);
        self::assertTrue($this->call('GET', "/api/utility/strom/meters/$b/dependents")['data']['references'][0]['last'] ?? null, 'der letzte in der Gruppe');
    }

    /** Sitzung aus der Antwort einer Anmeldung (Kopfzeile für call()). @return list<string> */
    private function cookieOf(array $r): array
    {
        preg_match('/et_session=([^;]+)/', $r['headers']['set-cookie'] ?? '', $m);
        return ['Cookie: et_session=' . ($m[1] ?? '')];
    }

    /**
     * v3.14.0 — „Zähler samt Daten löschen“ darf nur, wer die Installation verwaltet (wie „Neu anfangen“ und „Beispiel
     * verlassen“): Den Rückweg über die Sicherung davor darf ein Mitglied nicht gehen. Ein Mitglied bekommt 403, nichts ist
     * gelöscht und keine Sicherung entsteht; einen Zähler ohne Daten löscht es weiter. Ohne Anmeldung gibt es keine Rollen:
     * Dort geht der Weg für jeden wie bisher.
     */
    public function testOnlyAdminsDeleteWithDataWithoutLoginAsBefore(): void
    {
        $this->startServer(['language' => 'de']);
        [$a, $b] = $this->household();
        // ohne Anmeldung: wie bisher
        self::assertSame(200, $this->call('DELETE', "/api/utility/strom/meters/$b?with_data=1")['status'], 'ohne Anmeldung');
        // mit Anmeldung: Verwaltung und ein Mitglied
        $admin = $this->cookieOf($this->request('POST', '/api/session/password', ['Content-Type: application/json'], json_encode(['password' => 'geheim-123'])));
        self::assertSame(201, $this->call('POST', '/api/users', ['name' => 'Mia', 'password' => 'mias-passwort', 'role' => 'member'], $admin)['status']);
        $member = $this->cookieOf($this->request('POST', '/api/session', ['Content-Type: application/json'], json_encode(['name' => 'Mia', 'password' => 'mias-passwort'])));
        $snaps = $this->snapshots(HouseholdService::DELETE_PREFIX);
        $readings = count($this->file('strom/readings.json'));
        foreach (['1', 'true', 'ja', 'vielleicht'] as $flag) {   // ein unlesbarer Schalter zählt als gesetzt (403 vor 400)
            $r = $this->call('DELETE', "/api/utility/strom/meters/$a?with_data=$flag", null, $member);
            self::assertSame([403, 'errors.auth.adminOnly'], [$r['status'], $r['code']], "Mitglied, with_data=$flag: " . $r['body']);
        }
        self::assertSame($readings, count($this->file('strom/readings.json')), 'nichts gelöscht');
        self::assertContains($a, array_column($this->file('strom/meters.json'), 'id'));
        self::assertSame($snaps, $this->snapshots(HouseholdService::DELETE_PREFIX), 'keine Sicherung');
        // ohne Daten löscht ein Mitglied weiter (der gewohnte Weg); anlegen darf seit v3.15.0 (B-59) nur die Verwaltung
        $empty = (string)$this->call('POST', '/api/utility/strom/meters', ['name' => 'Leer'], $admin)['data']['id'];
        self::assertSame(200, $this->call('DELETE', "/api/utility/strom/meters/$empty", null, $member)['status'], 'Mitglied ohne Daten');
        // die Verwaltung darf
        self::assertSame(200, $this->call('DELETE', "/api/utility/strom/meters/$a?with_data=1", null, $admin)['status'], 'Verwaltung');
        self::assertSame([], $this->file('strom/readings.json'));
    }

    public function testAParentWithSubMetersStaysLocked(): void
    {
        $this->startServer(['language' => 'de']);
        [$a, $b] = $this->household();
        self::assertSame(200, $this->call('PATCH', "/api/utility/strom/meters/$b", ['parent_meter_id' => $a])['status']);
        self::assertSame(1, $this->call('GET', "/api/utility/strom/meters/$a/dependents")['data']['counts']['sub_meters']);
        self::assertFalse($this->call('GET', "/api/utility/strom/meters/$a/dependents")['data']['deletable_with_data']);
        $r = $this->call('DELETE', "/api/utility/strom/meters/$a?with_data=1");
        self::assertSame([400, 'errors.meter.isParent'], [$r['status'], $r['code']], $r['body']);
        self::assertSame([], $this->snapshots(HouseholdService::DELETE_PREFIX), 'kein Snapshot, nichts gelöscht');
        self::assertCount(2, $this->file('strom/meters.json'));
        self::assertCount(4, $this->file('strom/readings.json'));
        // der Unterzähler selbst geht samt Daten
        self::assertSame(200, $this->call('DELETE', "/api/utility/strom/meters/$b?with_data=1")['status']);
        self::assertSame([$a], array_column($this->file('strom/meters.json'), 'id'));
    }
}
