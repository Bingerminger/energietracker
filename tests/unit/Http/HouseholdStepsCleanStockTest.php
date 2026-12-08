<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Services\SettingsService;
use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.14.0 — Die Wege des neuen Einstiegs hinterlassen keinen Bestand, den die Diagnose bemängelt oder dessen Sicherung
 * sich nicht einspielt: nach „Neu anfangen“ (beide Varianten), jedem Beispielhaushalt, „Beispielhaushalt verlassen“
 * (Zum Stand davor, Leer anfangen) und „Zähler samt Daten löschen“ meldet `/api/health` keinen Fund (`data_issues`
 * 0), und der eigene Export spielt sich ohne Problem und ohne Einträge ohne Ziel (`unlinked`) ein.
 *
 * Der Haushalt davor ist bewusst verzweigt: Unterzähler mit Elternzähler, Zähler in einer Gruppe mit Vertrag an der
 * Gruppe, Tanks mit Lieferungen, ein Zähler mit Zeiträumen, eine Rechnung, ein Termin.
 */
#[CoversNothing]
final class HouseholdStepsCleanStockTest extends HttpServerTestCase
{
    /** @return array{status:int, body:string, data:mixed} (body: die Antwort roh, für die Form `{}` gegen `[]`) */
    private function call(string $method, string $path, mixed $payload = null): array
    {
        $r = $this->request($method, $path, ['Content-Type: application/json', "Origin: {$this->base}", 'X-ET-Language: de'],
            $payload === null ? null : json_encode($payload));
        $j = json_decode($r['body'], true);
        return ['status' => $r['status'], 'body' => $r['body'], 'data' => is_array($j) ? ($j['data'] ?? null) : null];
    }

    private function ok(string $method, string $path, mixed $payload = null, int $status = 200): mixed
    {
        $r = $this->call($method, $path, $payload);
        self::assertSame($status, $r['status'], "$method $path: " . substr($r['body'], 0, 500));
        return $r['data'];
    }

    /** Ein verzweigter eigener Haushalt über die API. */
    private function household(): void
    {
        $this->ok('PATCH', '/api/settings', ['active_utilities' => ['gas', 'strom', 'wasser', 'heizoel', 'pellets', 'fernwaerme'], 'setup_pending' => false]);
        $strom = (string)$this->ok('GET', '/api/utility/strom/meters')[0]['id'];
        $gas = (string)$this->ok('GET', '/api/utility/gas/meters')[0]['id'];
        $sub = (string)$this->ok('POST', '/api/utility/strom/meters', ['name' => 'Wallbox', 'installed_on' => '2024-01-01', 'parent_meter_id' => $strom], 201)['id'];
        $second = (string)$this->ok('POST', '/api/utility/strom/meters', ['name' => 'Einliegerwohnung', 'installed_on' => '2024-01-01'], 201)['id'];
        $group = (string)$this->ok('POST', '/api/utility/strom/meter-groups', ['name' => 'Haus gesamt'], 201)['id'];
        foreach ([$strom, $second] as $m) $this->ok('PATCH', "/api/utility/strom/meters/$m", ['meter_group_id' => $group]);
        foreach ([$strom => [18000, 19650], $sub => [300, 520], $second => [5000, 5600], $gas => [2000, 2530]] as $m => [$a, $b]) {
            $u = $m === $gas ? 'gas' : 'strom';
            $this->ok('POST', "/api/utility/$u/readings", ['meter_id' => $m, 'date' => '2024-01-02', 'counter' => $a], 201);
            $this->ok('POST', "/api/utility/$u/readings", ['meter_id' => $m, 'date' => '2024-07-01', 'counter' => $b], 201);
        }
        $this->ok('POST', '/api/utility/strom/contracts', ['meter_group_id' => $group, 'provider' => 'Stadtwerk Muster', 'start' => '2024-01-01',
            'working_prices' => [['from' => '2024-01-01', 'ct_per_kwh' => 30]], 'advance_payments' => [['from' => '2024-01-01', 'amount_eur' => 90]]], 201);
        $this->ok('POST', '/api/utility/gas/contracts', ['meter_id' => $gas, 'provider' => 'Gaswerk Muster', 'start' => '2024-01-01',
            'working_prices' => [['from' => '2024-01-01', 'ct_per_kwh' => 9.5]]], 201);
        $this->ok('POST', '/api/utility/gas/bills', ['meter_id' => $gas, 'period_from' => '2024-01-01', 'period_to' => '2024-12-31', 'issued_on' => '2025-01-20'], 201);
        foreach (['heizoel' => ['Erdtank', 4000, 1500], 'pellets' => ['Lagerraum', 6000, 3000]] as $u => [$name, $cap, $qty]) {
            $tank = (string)$this->ok('POST', "/api/utility/$u/meters", ['name' => $name, 'capacity' => $cap, 'initial_stock' => 800, 'installed_on' => '2024-01-01'], 201)['id'];
            $this->ok('POST', "/api/utility/$u/deliveries", ['meter_id' => $tank, 'date' => '2024-10-07', 'quantity' => $qty, 'total_eur' => 1400], 201);
        }
        $fw = (string)$this->ok('POST', '/api/utility/fernwaerme/meters', ['name' => 'Übergabestation', 'installed_on' => '2024-01-01', 'capture' => 'period'], 201)['id'];
        $this->ok('POST', '/api/utility/fernwaerme/periods', ['meter_id' => $fw, 'from' => '2024-01-01', 'to' => '2024-12-31', 'value' => 9100], 201);
        $this->ok('POST', '/api/reminders', ['title' => 'Wartung Therme', 'next_due' => '2027-03-01'], 201);
    }

    /** Kein Fund im Bestand, und der eigene Export spielt sich ohne Problem und ohne Einträge ohne Ziel ein. */
    private function assertClean(string $after): void
    {
        $h = $this->ok('GET', '/api/health');
        self::assertSame(0, $h['data_issues']['count'] ?? null, "$after: Funde " . json_encode($this->ok('GET', '/api/diagnostics')['data_issues'] ?? null));
        $export = $this->ok('GET', '/api/backup/export');
        $dry = $this->call('POST', '/api/backup/import?dry_run=1', $export);
        self::assertSame(200, $dry['status'], "$after: " . substr($dry['body'], 0, 500));
        self::assertSame([[], [], []], [$dry['data']['problems'] ?? null, $dry['data']['unlinked'] ?? null, $dry['data']['outdated'] ?? null],
            "$after: " . json_encode([$dry['data']['unlinked'] ?? null, $dry['data']['outdated'] ?? null]));
        // die Form der Antwort: ohne Hinweise je ein leeres Objekt `{}`, nicht `[]` (wie `data_issues.kinds`)
        foreach (['unlinked', 'outdated'] as $k) self::assertMatchesRegularExpression('/"' . $k . '":\s*\{\s*\}/', $dry['body'], "$after: $k als {}");
    }

    public function testEveryStepOfTheNewStartLeavesACleanStock(): void
    {
        $this->startServer(['language' => 'de']);
        $this->household();
        $this->assertClean('eigener Haushalt');

        $this->ok('POST', '/api/household/reset', ['mode' => 'keep_structure', 'confirm' => 'NEU']);
        $this->assertClean('Neu anfangen: Zähler und Verträge behalten');

        foreach (SettingsService::PERSONAS as $persona) {
            $this->ok('POST', '/api/demo/import', ['force' => true, 'persona' => $persona]);
            $this->assertClean("Beispielhaushalt $persona");
        }
        $this->ok('POST', '/api/demo/leave', ['to' => 'before']);
        $this->assertClean('Beispielhaushalt verlassen: Zum Stand davor');
        self::assertSame(3, count($this->ok('GET', '/api/utility/strom/meters')), 'der Stand davor ist wieder da');

        $this->ok('POST', '/api/demo/import', ['force' => true, 'persona' => 'eigenheim-modern']);
        $this->ok('POST', '/api/demo/leave', ['to' => 'empty']);
        $this->assertClean('Beispielhaushalt verlassen: Leer anfangen');

        $this->ok('POST', '/api/household/reset', ['mode' => 'empty', 'confirm' => 'NEU']);
        $this->assertClean('Neu anfangen: ganz leer');
    }

    /**
     * „Zähler samt Daten löschen“ nimmt die Verweise anderer Einträge mit (die Gruppe verliert den Zähler, der Vertrag an
     * der Gruppe bleibt an ihr). Elternzähler und Unterzähler löscht der Weg nicht (eigene Meldung), dort entsteht nichts.
     */
    public function testDeletingAMeterWithItsDataLeavesNoEntryWithoutItsTarget(): void
    {
        $this->startServer(['language' => 'de']);
        $this->household();
        $second = array_values(array_filter($this->ok('GET', '/api/utility/strom/meters'), fn($m) => $m['name'] === 'Einliegerwohnung'))[0]['id'];
        $this->ok('DELETE', "/api/utility/strom/meters/$second?with_data=1");
        $this->assertClean('Zähler einer Gruppe samt Daten gelöscht');
        $tank = (string)$this->ok('GET', '/api/utility/heizoel/meters')[0]['id'];
        $this->ok('DELETE', "/api/utility/heizoel/meters/$tank?with_data=1");
        $this->assertClean('Tank samt Lieferungen gelöscht');
    }
}
