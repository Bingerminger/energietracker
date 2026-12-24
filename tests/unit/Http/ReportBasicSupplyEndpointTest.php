<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.15.0 (GitHub #120) — Der CHANGELOG 3.14.0 sagte `basic_supply` an der Vertragszeile des Jahresberichts zu. Gesetzt
 * war es nur an der internen Zeile (ReportModelService::contractFacts); `GET /api/reports/yearly` lieferte es nicht.
 * Jetzt trägt der Eintrag in `model.agenda.timelines[]` (je laufendem Vertrag) `basic_supply: true` in der
 * Grundversorgung, sonst fehlt das Feld (additiv, nur wenn wahr). Die Zusage hält dieser Test an der Antwort, die Doku
 * (`api.md` DE und EN) an derselben Zeile.
 *
 * Erfundene Verträge („Stadtwerke Musterstadt“), Beginn 2020 ohne Ende: an jedem Tag nach 2020 laufend, der Test hängt
 * nicht vom heutigen Tag ab.
 */
#[CoversNothing]
final class ReportBasicSupplyEndpointTest extends HttpServerTestCase
{
    /** @return array{status:int, body:string, data:mixed} */
    private function call(string $method, string $path, mixed $payload = null): array
    {
        $r = $this->request($method, $path, ['Content-Type: application/json', "Origin: {$this->base}", 'X-ET-Language: de'],
            $payload === null ? null : json_encode($payload));
        return ['status' => $r['status'], 'body' => $r['body'], 'data' => (json_decode($r['body'], true) ?? [])['data'] ?? null];
    }

    private function contract(string $u, string $meter, array $extra): void
    {
        foreach ([['2025-01-01', 100], ['2025-06-01', 600]] as [$d, $c]) {
            $r = $this->call('POST', "/api/utility/$u/readings", ['meter_id' => $meter, 'date' => $d, 'counter' => $c]);
            self::assertSame(201, $r['status'], $r['body']);
        }
        $r = $this->call('POST', "/api/utility/$u/contracts", $extra + ['meter_id' => $meter, 'provider' => 'Stadtwerke Musterstadt',
            'start' => '2020-01-01', 'working_prices' => [['from' => '2020-01-01', 'ct_per_kwh' => 12.0]],
            'base_prices' => [['from' => '2020-01-01', 'eur_per_month' => 10.0]], 'advance_payments' => [['from' => '2020-01-01', 'amount_eur' => 60.0]]]);
        self::assertSame(201, $r['status'], $r['body']);
    }

    public function testTheContractLineOfTheYearlyReportCarriesBasicSupply(): void
    {
        $this->startServer(['language' => 'de', 'country' => 'DE', 'active_utilities' => ['gas', 'strom']], ['ET_WEATHER' => 'off']);
        // Grundversorgung ohne Ende und mit eingetragenem Ende (auch vor dem Ende gilt die Grundversorgung, v3.14.0)
        $this->contract('gas', 'm_gas_default', ['supply_kind' => 'basic']);
        $made = $this->call('POST', '/api/utility/gas/meters', ['name' => 'Anbau', 'installed_on' => '2020-01-01']);
        self::assertSame(201, $made['status'], $made['body']);
        $this->contract('gas', (string)$made['data']['id'], ['supply_kind' => 'basic', 'end' => '2099-12-31', 'notice_period_months' => 3]);
        // Gegenstück: Sondervertrag mit Frist, ohne Grundversorgung
        $this->contract('strom', 'm_strom_default', ['supply_kind' => 'special', 'notice_period_months' => 1]);

        $r = $this->call('GET', '/api/reports/yearly?year=2025');
        self::assertSame(200, $r['status'], substr($r['body'], 0, 400) . "\n" . $this->serverLogTail());
        $all = (array)($r['data']['model']['agenda']['timelines'] ?? []);
        $lines = array_column(array_filter($all, fn($l) => $l['utility'] === 'gas'), null, 'meter_name');
        $gas = array_map('strval', array_keys($lines));
        sort($gas);
        self::assertSame(['Anbau', 'Hauptzähler'], $gas, json_encode($r['data']['model']['agenda'] ?? null));
        $strom = array_values(array_filter($all, fn($l) => $l['utility'] === 'strom'));
        self::assertCount(1, $strom, json_encode($r['data']['model']['agenda'] ?? null));

        // Grundversorgung: das Feld an der Zeile, dasselbe Urteil wie im Bild der Druckansicht
        foreach (['Hauptzähler', 'Anbau'] as $name) {
            self::assertTrue($lines[$name]['basic_supply'] ?? null, "Gas in der Grundversorgung ($name): " . json_encode($lines[$name]));
            self::assertSame('basic_supply', $lines[$name]['explainer']['notice_basis'] ?? null, $name);
        }
        self::assertTrue($lines['Hauptzähler']['explainer']['is_open_ended'], 'ohne Ende');
        self::assertFalse($lines['Anbau']['explainer']['is_open_ended'], 'mit eingetragenem Ende');
        // Sondervertrag: kein Feld (nur wenn wahr), kein `notice_basis` im Bild (sonst prüfte die Zeile oben nichts)
        self::assertArrayNotHasKey('basic_supply', $strom[0], 'Sondervertrag: ' . json_encode($strom[0]));
        self::assertArrayNotHasKey('notice_basis', $strom[0]['explainer']);
    }

    /** Die Referenz nennt das Feld an derselben Zeile wie die Antwort (Lektion 31). */
    public function testTheApiReferenceNamesTheField(): void
    {
        $root = dirname(__DIR__, 3);
        foreach (['docs/referenz/api.md', 'docs/en/referenz/api.md'] as $file) {
            $md = (string)file_get_contents("$root/$file");
            self::assertSame(1, preg_match('/^\| `agenda` \|(.*)$/mu', $md, $m), "$file: Zeile `agenda` des Jahresberichts fehlt");
            self::assertStringContainsString('timelines[]', $m[1], $file);
            self::assertMatchesRegularExpression('/\*\(?v3\.15\.0\)?\*[^|]*`basic_supply: true`/u', $m[1], "$file: `basic_supply` an `agenda.timelines[]` (v3.15.0)");
        }
    }
}
