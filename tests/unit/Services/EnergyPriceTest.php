<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ConversionFactorService;
use Energietracker\Services\EnergyPriceService;
use Energietracker\Services\SummaryService;
use Energietracker\Tests\Services\Mcp\McpHouseholdTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (F1048, GitHub #84) — Preise für das Energie-Dashboard von Home Assistant in `GET /api/summary` (`price` je
 * Zähler, `group_contract.price` am Gerät der Gruppe). Alle Erwartungen von Hand gerechnet, feste Tage, erfundene Verträge.
 */
#[CoversClass(EnergyPriceService::class)]
#[CoversClass(SummaryService::class)]
final class EnergyPriceTest extends McpHouseholdTestCase
{
    /** @return array<string,mixed> Zähler in /api/summary */
    private function summaryRow(string $utility, string $id, string $today): array
    {
        foreach ($this->svc(SummaryService::class)->build($utility, null, $today)['meters'] as $m) if ($m['meter_id'] === $id) return $m;
        self::fail("Zähler $id fehlt");
    }

    /** @param array<string,mixed> $c */
    private function contract(string $utility, array $c): void
    {
        $this->contracts->create($utility, $c + ['provider' => 'Musterwerk']);
    }

    public function testElectricityPriceInTheMainUnitPerKwhAndTheNextChangeAtMidnight(): void
    {
        $this->meters('strom', ['m_s' => 'Haus']);
        $this->contract('strom', ['meter_id' => 'm_s', 'start' => '2026-01-01',
            'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 30.5], ['from' => '2027-01-01', 'ct_per_kwh' => 32.0]],
            'base_prices' => [['from' => '2026-01-01', 'eur_per_month' => 12.4]]]);
        $p = $this->summaryRow('strom', 'm_s', '2026-12-15')['price'];
        self::assertSame(EnergyPriceService::VALUE_KEYS, array_slice(array_keys($p), 0, count(EnergyPriceService::VALUE_KEYS)), 'Klasse A: jeder Schlüssel da');
        self::assertSame(0.305, $p['working_price'], '30,5 ct = 0,305 €/kWh');
        self::assertSame(0.4, $p['base_price_day'], '12,40 € / 31 Tage im Dezember');
        self::assertNull($p['working_price_m3'], 'nur Gas');
        self::assertNull($p['drinking_water_price'], 'nur Wasser');
        self::assertFalse($p['assumed']);
        self::assertSame('2027-01-01', $p['next']['date'], 'Preiswechsel zum 01.01.');
        self::assertSame('2027-01-01T00:00:00+01:00', $p['next']['at'], 'Mitternacht in der Zone der Installation (Winterzeit)');
        self::assertSame(0.32, $p['next']['working_price']);
        self::assertSame(0.4, $p['next']['base_price_day'], 'Januar hat auch 31 Tage');
    }

    public function testTheStandingChargePerDayFollowsTheLengthOfTheMonth(): void
    {
        $this->meters('strom', ['m_s' => 'Haus']);
        $this->contract('strom', ['meter_id' => 'm_s', 'start' => '2026-01-01',
            'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 30.0]], 'base_prices' => [['from' => '2026-01-01', 'eur_per_month' => 12.4]]]);
        $p = $this->summaryRow('strom', 'm_s', '2026-01-20')['price'];
        self::assertSame(0.4, $p['base_price_day'], '12,40 € / 31');
        self::assertSame('2026-02-01', $p['next']['date'], 'der Februar ist kürzer');
        self::assertSame(round(12.4 / 28, 6), $p['next']['base_price_day'], '12,40 € / 28 = 0,442857');
        self::assertSame(0.3, $p['next']['working_price'], 'der Arbeitspreis bleibt');
        // Summe der Tage = Grundpreis des Monats, wie die Monatszeile
        self::assertEqualsWithDelta(12.4, $p['next']['base_price_day'] * 28, 0.00002);
        // im Sommer mit Sommerzeit
        $s = $this->summaryRow('strom', 'm_s', '2026-06-10')['price'];
        self::assertSame('2026-07-01T00:00:00+02:00', $s['next']['at']);
        self::assertSame(0.4, $s['next']['base_price_day'], 'Juli 31 Tage');
        self::assertSame(round(12.4 / 30, 6), $s['base_price_day'], 'Juni 30 Tage');
    }

    public function testGasPerKwhAndPerCubicMetreWithTheFactorOfTheDay(): void
    {
        $this->settings->set(['gas_conversion_factors' => [['from' => null, 'kwh_per_m3' => 10.0],
            ['from' => '2026-12-20', 'zustandszahl' => 0.95, 'brennwert' => 11.2]]]);
        $this->meters('gas', ['m_g' => 'Gas']);
        $this->contract('gas', ['meter_id' => 'm_g', 'start' => '2026-01-01',
            'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 10.0]], 'base_prices' => [['from' => '2026-01-01', 'eur_per_month' => 15.5]]]);
        $p = $this->summaryRow('gas', 'm_g', '2026-12-15')['price'];
        self::assertSame(0.1, $p['working_price'], 'je kWh');
        self::assertSame(10.0, $p['gas_factor']);
        self::assertSame(1.0, $p['working_price_m3'], '0,10 €/kWh × 10,0 kWh/m³');
        self::assertSame(0.5, $p['base_price_day'], '15,50 € / 31');
        self::assertSame('2026-12-20', $p['next']['date'], 'neuer Brennwert mitten im Monat');
        self::assertSame(10.64, $p['next']['gas_factor'], '0,95 × 11,2');
        self::assertSame(1.064, $p['next']['working_price_m3']);
        self::assertSame(0.1, $p['next']['working_price'], 'je kWh unverändert');
    }

    public function testWaterIsDrinkingPlusWastewaterWhenTheWastewaterFollowsThisMeter(): void
    {
        $this->meters('wasser', ['m_w' => 'Wasser', 'm_sw' => 'Abwasser']);
        $water = fn(string $basis) => ['meter_id' => 'm_w', 'start' => '2026-01-01',
            'trinkwasser' => ['working_prices' => [['from' => '2026-01-01', 'ct_per_m3' => 250.0]], 'base_prices' => [['from' => '2026-01-01', 'eur_per_month' => 8.5]]],
            'schmutzwasser' => ['basis' => $basis, 'working_prices' => [['from' => '2026-01-01', 'ct_per_m3' => 280.0]], 'base_prices' => [['from' => '2026-01-01', 'eur_per_month' => 3.1]]]
                + ($basis === 'separater_zaehler' ? ['separater_zaehler_meter_id' => 'm_sw'] : []),
            'niederschlagswasser' => ['rates' => [['from' => '2026-01-01', 'eur_per_m2_year' => 1.4, 'versiegelte_flaeche_m2' => 120]]]];
        $this->contract('wasser', $water('trinkwasser'));
        $p = $this->summaryRow('wasser', 'm_w', '2026-11-13')['price'];
        self::assertSame(5.3, $p['working_price'], '2,50 + 2,80 €/m³');
        self::assertSame(2.5, $p['drinking_water_price']);
        self::assertSame(2.8, $p['wastewater_price']);
        self::assertSame(round((8.5 + 3.1 + 1.4 * 120 / 12) / 30, 6), $p['base_price_day'], '(8,50 + 3,10 + 14,00) / 30 Tage');
        // getrennter Schmutzwasserzähler: an diesem Zähler nur Trinkwasser
        $this->store->write('wasser/contracts.json', []);
        $this->contract('wasser', $water('separater_zaehler'));
        $q = $this->summaryRow('wasser', 'm_w', '2026-11-13')['price'];
        self::assertSame(2.5, $q['working_price']);
        self::assertSame(2.8, $q['wastewater_price'], 'als Angabe');
    }

    /**
     * v3.15.0 (E45) — Ein Abzugszähler (Garten, `abzug_meter_ids` mit Basis `trinkwasser_minus_abzug`) ohne eigenen Vertrag
     * bekommt als `price` nur den Trinkwasserpreis aus dem Vertrag des Hauptzählers am Tag; Schmutzwasser und Grundpreis
     * bleiben leer. Der nächste Wechsel folgt dem Vertrag des Hauptzählers; zieht der Folgevertrag den Garten nicht mehr ab,
     * ist der Preis ab dann leer. Ein eigener Vertrag des Gartens geht vor. Bis zur Nacharbeit: alle Werte `null`.
     */
    public function testAGardenMeterGetsTheDrinkingWaterPriceOfTheMainMeter(): void
    {
        $this->meters('wasser', ['m_w' => 'Haus', 'm_g' => 'Garten']);
        $main = fn(string $start, ?string $end, string $basis, array $tw) => ['meter_id' => 'm_w', 'start' => $start, 'end' => $end, 'auto_renews' => false,
            'trinkwasser' => ['working_prices' => $tw, 'base_prices' => [['from' => $start, 'eur_per_month' => 8.5]]],
            'schmutzwasser' => ['basis' => $basis, 'working_prices' => [['from' => $start, 'ct_per_m3' => 280.0]], 'base_prices' => [['from' => $start, 'eur_per_month' => 3.1]]]
                + ($basis === 'trinkwasser_minus_abzug' ? ['abzug_meter_ids' => ['m_g']] : [])];
        $this->contract('wasser', $main('2026-01-01', null, 'trinkwasser_minus_abzug',
            [['from' => '2026-01-01', 'ct_per_m3' => 250.0], ['from' => '2027-01-01', 'ct_per_m3' => 260.0]]));
        $id = (string)$this->contracts->list('wasser', 'm_w')[0]['id'];
        $g = $this->summaryRow('wasser', 'm_g', '2026-11-13')['price'];
        self::assertSame([2.5, 2.5, null, null], [$g['working_price'], $g['drinking_water_price'], $g['wastewater_price'], $g['base_price_day']],
            'nur Trinkwasser 2,50 €/m³, kein Abwasser, kein Grundpreis');
        self::assertSame([$id, false], [$g['contract_id'], $g['assumed']], 'Vertrag des Hauptzählers');
        self::assertSame(['2027-01-01', 2.6, null], [$g['next']['date'], $g['next']['working_price'], $g['next']['wastewater_price']],
            'der Monatserste ohne Grundpreis ist kein Wechsel; der neue Trinkwasserpreis ist einer');
        self::assertSame(5.3, $this->summaryRow('wasser', 'm_w', '2026-11-13')['price']['working_price'], 'der Hauptzähler wie bisher: 2,50 + 2,80');
        // E11: die KI liest denselben Preis (lesend), mit der Herkunft der Trinkwasserpreise
        $ki = $this->tool('get_overview', [], '2026-11-13');
        $row = array_values(array_filter($ki['meters'], fn($r) => $r['id'] === 'm_g'))[0];
        self::assertSame(['value' => 2.5, 'unit' => 'EUR/m³', 'basis' => 'entered'], $row['dashboard_price']['working_price']);
        self::assertArrayNotHasKey('base_price_day', $row['dashboard_price']);

        // der Folgevertrag zieht den Garten nicht mehr ab: ab seinem Beginn kein Preis am Garten
        $this->store->write('wasser/contracts.json', []);
        $this->contract('wasser', $main('2026-01-01', '2026-12-31', 'trinkwasser_minus_abzug', [['from' => '2026-01-01', 'ct_per_m3' => 250.0]]));
        $this->contract('wasser', $main('2027-01-01', null, 'trinkwasser', [['from' => '2027-01-01', 'ct_per_m3' => 260.0]]));
        $h = $this->summaryRow('wasser', 'm_g', '2026-12-15')['price'];
        self::assertSame(2.5, $h['working_price']);
        self::assertSame(['2027-01-01', null, null], [$h['next']['date'], $h['next']['working_price'], $h['next']['drinking_water_price']]);
        self::assertNull($this->summaryRow('wasser', 'm_g', '2027-01-15')['price']['working_price'], 'nicht mehr abgezogen');

        // ein eigener Vertrag des Gartens geht vor (wie die Monatszeilen ihn rechnen)
        $this->contract('wasser', ['meter_id' => 'm_g', 'start' => '2026-01-01',
            'trinkwasser' => ['working_prices' => [['from' => '2026-01-01', 'ct_per_m3' => 300.0]]]]);
        $own = $this->summaryRow('wasser', 'm_g', '2026-12-15')['price'];
        self::assertSame(3.0, $own['working_price']);
        self::assertSame((string)$this->contracts->list('wasser', 'm_g')[0]['id'], $own['contract_id']);
    }

    /**
     * v3.15.0 (P4b-F8) — Mit § 14a Modul 1 kann der Grundpreis je Tag negativ sein (die Reduzierung ist größer als der
     * Grundpreis); der Sensor zeigt ihn so, und die Anleitung Home Assistant sagt es (DE/EN, `doc-claim: dashboard-prices`).
     */
    public function testTheStandingChargePerDayIsNegativeWhenModuleOneExceedsIt(): void
    {
        $this->meters('strom', ['m_wp' => 'Wärmepumpe']);
        $this->contract('strom', ['meter_id' => 'm_wp', 'start' => '2026-01-01', 'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 28.0]],
            'base_prices' => [['from' => '2026-01-01', 'eur_per_month' => 6.4]], 'grid_reduction' => [['from' => '2026-01-01', 'eur_per_year' => 110.0]]]);
        $p = $this->summaryRow('strom', 'm_wp', '2026-11-13')['price'];
        self::assertSame(round((6.4 - 110.0 / 12) / 30, 6), $p['base_price_day'], '(6,40 − 9,17) / 30 = −0,092222');
        self::assertLessThan(0.0, $p['base_price_day']);
        $root = dirname(__DIR__, 3);
        foreach (['docs/anleitungen/home-assistant.md' => 'negativ', 'docs/en/anleitungen/home-assistant.md' => 'negative'] as $rel => $word) {
            self::assertSame(1, preg_match('/<!-- doc-claim: dashboard-prices -->(.*?)<!-- \/doc-claim -->/s', (string)file_get_contents("$root/$rel"), $m), $rel);
            self::assertMatchesRegularExpression('/14a[^.]*?' . $word . '/s', $m[1], "$rel: negativer Grundpreis mit § 14a Modul 1");
        }
    }

    /** v3.15.0 (E45) — Die Anleitung Home Assistant (DE/EN, `doc-claim: garden-price`) sagt, was der Garten bekommt und wie man doppelt Zählen vermeidet. */
    public function testTheGuideSaysWhatTheGardenMeterGets(): void
    {
        $root = dirname(__DIR__, 3);
        foreach (['docs/anleitungen/home-assistant.md' => ['Trinkwasserpreis', 'ohne Abwasser', 'ohne Grundpreis', 'doppelt'],
                  'docs/en/anleitungen/home-assistant.md' => ['drinking water', 'without wastewater', 'without a standing charge', 'twice']] as $rel => $words) {
            self::assertSame(1, preg_match('/<!-- doc-claim: garden-price -->(.*?)<!-- \/doc-claim -->/s', (string)file_get_contents("$root/$rel"), $m), $rel);
            $text = preg_replace('/\s+/', ' ', $m[1]);
            foreach ($words as $w) self::assertStringContainsString($w, $text, "$rel: $w");
        }
    }

    public function testRegistersOfAGroupContractCarryTheirOwnPriceAndTheGroupTheStandingChargeOnce(): void
    {
        $dev = fn(string $id) => [['id' => "d_$id", 'serial' => null, 'installed_on' => '2020-01-01', 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null]];
        $meter = fn(string $id, string $name) => ['id' => $id, 'name' => $name, 'icon' => '', 'created_at' => '2020-01-01',
            'active' => true, 'notes' => '', 'meter_group_id' => 'g_dt', 'devices' => $dev($id)];
        $this->meters('strom', []);
        $this->store->write('strom/meters.json', [$meter('m_ht', 'HT'), $meter('m_nt', 'NT')]);
        $this->store->write('strom/meter_groups.json', [['id' => 'g_dt', 'name' => 'Doppeltarif', 'created_at' => '2020-01-01']]);
        $this->counters('strom', ['m_ht' => self::monthly('2026-01', '2026-11', 150.0), 'm_nt' => self::monthly('2026-01', '2026-11', 90.0)]);
        $this->contract('strom', ['meter_id' => null, 'meter_group_id' => 'g_dt', 'start' => '2026-01-01',
            'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 25.0]],
            'working_prices_by_meter' => ['m_ht' => [['from' => '2026-01-01', 'ct_per_kwh' => 27.0]], 'm_nt' => [['from' => '2026-01-01', 'ct_per_kwh' => 19.0]]],
            'base_prices' => [['from' => '2026-01-01', 'eur_per_month' => 9.0]], 'advance_payments' => [['from' => '2026-01-01', 'amount_eur' => 95.0]]]);
        $ht = $this->summaryRow('strom', 'm_ht', '2026-11-13');
        $nt = $this->summaryRow('strom', 'm_nt', '2026-11-13');
        self::assertSame(0.27, $ht['price']['working_price'], 'Preis des Zählwerks, nicht der allgemeine');
        self::assertSame(0.19, $nt['price']['working_price']);
        self::assertNull($ht['price']['base_price_day'], 'kein Grundpreis am Zählwerk');
        self::assertNull($nt['price']['base_price_day']);
        $g = $ht['group_contract']['price'];
        self::assertSame(0.3, $g['base_price_day'], '9,00 € / 30 Tage, einmal am Gerät der Gruppe');
        self::assertNull($g['working_price'], 'am Gerät der Gruppe kein Arbeitspreis');
        self::assertSame($g, $nt['group_contract']['price'], 'an jedem Mitglied dieselbe Gruppe');
        self::assertSame('2026-12-01', $g['next']['date']);
        self::assertSame(round(9.0 / 31, 6), $g['next']['base_price_day']);
        self::assertNull($ht['price']['next'], 'Zählwerk ohne Wechsel im Horizont: der Grundpreis gehört der Gruppe');
    }

    public function testFeedInTariffAndTheGridReductionOfModuleOne(): void
    {
        $this->meters('pv_einspeisung', ['m_e' => 'Einspeisung']);
        $this->contract('pv_einspeisung', ['meter_id' => 'm_e', 'start' => '2026-01-01', 'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 8.11]]]);
        self::assertSame(0.0811, $this->summaryRow('pv_einspeisung', 'm_e', '2026-11-13')['price']['working_price'], 'Einspeisevergütung je kWh');
        // § 14a Modul 1: die Reduzierung steckt im Grundpreis wie in den Monatszeilen
        $this->meters('strom', ['m_wp' => 'Wärmepumpe']);
        $this->contract('strom', ['meter_id' => 'm_wp', 'start' => '2026-01-01', 'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 28.0]],
            'base_prices' => [['from' => '2026-01-01', 'eur_per_month' => 12.0]], 'grid_reduction' => [['from' => '2026-01-01', 'eur_per_year' => 110.0]]]);
        self::assertSame(round((12.0 - 110.0 / 12) / 30, 6), $this->summaryRow('strom', 'm_wp', '2026-11-13')['price']['base_price_day'], '(12,00 − 9,17) / 30');
    }

    public function testWithoutContractsAndForTanksAndGenerationThereIsNoPrice(): void
    {
        $this->meters('strom', ['m_s' => 'Haus']);
        $p = $this->summaryRow('strom', 'm_s', '2026-11-13')['price'];
        self::assertSame(array_fill_keys(EnergyPriceService::VALUE_KEYS, null), array_intersect_key($p, array_flip(EnergyPriceService::VALUE_KEYS)));
        self::assertNull($p['next']);
        self::assertNull($p['contract_id']);
        $this->meters('pv_erzeugung', ['m_pv' => 'PV']);
        self::assertNull($this->summaryRow('pv_erzeugung', 'm_pv', '2026-11-13')['price'], 'Erzeugung: keine Verträge');
        $this->meters('heizoel', ['m_o' => 'Tank'], ['m_o' => ['capacity' => 3000, 'capacity_unit' => 'L', 'initial_stock' => 1000]]);
        self::assertNull($this->summaryRow('heizoel', 'm_o', '2026-11-13')['price'], 'Tank: keine Quelle im Energie-Dashboard');
    }

    public function testAnEndedContractRunsOnAsAssumedAndAFutureContractIsTheNextChange(): void
    {
        $this->meters('strom', ['m_s' => 'Haus']);
        $this->contract('strom', ['meter_id' => 'm_s', 'start' => '2025-07-01', 'end' => '2026-06-30',
            'working_prices' => [['from' => '2025-07-01', 'ct_per_kwh' => 30.0]]]);
        $p = $this->summaryRow('strom', 'm_s', '2026-11-13')['price'];
        self::assertSame(0.3, $p['working_price'], 'läuft ohne Kündigung weiter');
        self::assertTrue($p['assumed']);
        // ohne Verlängerung und mit einem Folgevertrag ab dem 01.02.: heute nichts, als Nächstes der neue Vertrag
        $this->store->write('strom/contracts.json', []);
        $this->contract('strom', ['meter_id' => 'm_s', 'start' => '2025-07-01', 'end' => '2026-06-30', 'auto_renews' => false,
            'working_prices' => [['from' => '2025-07-01', 'ct_per_kwh' => 30.0]]]);
        $this->contract('strom', ['meter_id' => 'm_s', 'start' => '2027-02-01', 'working_prices' => [['from' => '2027-02-01', 'ct_per_kwh' => 26.0]]]);
        $q = $this->summaryRow('strom', 'm_s', '2026-11-13')['price'];
        self::assertNull($q['working_price']);
        self::assertSame('2027-02-01', $q['next']['date']);
        self::assertSame(0.26, $q['next']['working_price']);
    }

    /** Die API-Referenz (DE und EN, `doc-claim: dashboard-price`) nennt jeden Schlüssel des Blocks und keinen, den es nicht gibt. */
    public function testTheApiReferenceNamesEveryKeyOfTheBlock(): void
    {
        $this->meters('strom', ['m_s' => 'Haus']);
        $keys = array_keys($this->summaryRow('strom', 'm_s', '2026-11-13')['price']);
        $root = dirname(__DIR__, 3);
        foreach (['docs/referenz/api.md', 'docs/en/referenz/api.md'] as $rel) {
            $doc = (string)file_get_contents("$root/$rel");
            self::assertSame(1, preg_match('/<!-- doc-claim: dashboard-price -->(.*?)<!-- \/doc-claim -->/s', $doc, $m), "$rel: Abschnitt fehlt");
            preg_match_all('/^\| (`[^|]+)\|/m', $m[1], $rows);
            $named = [];
            foreach ($rows[1] as $cell) { preg_match_all('/`([a-z_0-9]+)`/', $cell, $k); array_push($named, ...$k[1]); }
            sort($named);
            $want = $keys;
            sort($want);
            self::assertSame($want, $named, "$rel: Schlüssel des Blocks");
        }
    }

    /**
     * Die Anleitung Home Assistant (DE/EN, `doc-claim: dashboard-prices`) nennt die Einheiten und Regeln, die der Block hat:
     * Grundpreis je Tag = Monat geteilt durch seine Tage (hier nachgerechnet), Wechsel um Mitternacht, § 14a Modul 1.
     */
    public function testTheGuideStatesWhatTheBlockCarries(): void
    {
        $root = dirname(__DIR__, 3);
        foreach (['docs/anleitungen/home-assistant.md', 'docs/en/anleitungen/home-assistant.md'] as $rel) {
            $doc = (string)file_get_contents("$root/$rel");
            self::assertSame(1, preg_match('/<!-- doc-claim: dashboard-prices -->(.*?)<!-- \/doc-claim -->/s', $doc, $m), $rel);
            foreach (['`EUR/kWh`', '`EUR/m³`', '`EUR/day`', '§ 14a', 'Modul 1', 'm³'] as $w) {
                self::assertStringContainsString(str_replace('Modul', $rel === 'docs/anleitungen/home-assistant.md' ? 'Modul' : 'module', $w), $m[1], "$rel: $w");
            }
        }
        // die Regel selbst: Monat / Tage des Monats, je Tag, und `next.at` ist Mitternacht
        $this->meters('strom', ['m_s' => 'Haus']);
        $this->contract('strom', ['meter_id' => 'm_s', 'start' => '2026-01-01', 'base_prices' => [['from' => '2026-01-01', 'eur_per_month' => 9.0]]]);
        $p = $this->summaryRow('strom', 'm_s', '2026-02-10')['price'];
        self::assertSame(round(9.0 / 28, 6), $p['base_price_day']);
        self::assertStringEndsWith('T00:00:00+01:00', $p['next']['at']);
    }

    /** E11 (B-61): Die KI liest dieselben Preise (lesend, `get_overview`), sie schlägt nichts vor. */
    public function testTheAiReadsTheSamePricesInTheOverview(): void
    {
        $this->meters('strom', ['m_s' => 'Haus']);
        $this->contract('strom', ['meter_id' => 'm_s', 'start' => '2026-01-01',
            'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 30.5], ['from' => '2027-01-01', 'ct_per_kwh' => 32.0]],
            'base_prices' => [['from' => '2026-01-01', 'eur_per_month' => 12.4]]]);
        $ki = $this->tool('get_overview', [], '2026-12-15');
        $m = array_values(array_filter($ki['meters'], fn($r) => $r['id'] === 'm_s'))[0];
        self::assertSame(['value' => 0.305, 'unit' => 'EUR/kWh', 'basis' => 'entered'], $m['dashboard_price']['working_price']);
        self::assertSame(['value' => 0.4, 'unit' => 'EUR/day', 'basis' => 'entered'], $m['dashboard_price']['base_price_day']);
        self::assertSame('2027-01-01', $m['dashboard_price']['next_change']);
        self::assertArrayNotHasKey('working_price_m3', $m['dashboard_price'], 'nur Gas');
    }

    /**
     * Ansicht gegen Ansicht am unordentlichen Testhaushalt: Der Arbeitspreis des Tags ist der Preis der Vertragskarte (Zähler
     * ohne Gruppe), und die Grundpreise je Tag eines ganzen Monats ergeben den Grundpreis der Monatszeile.
     */
    public function testTheMessyHouseholdAgreesWithTheContractCardAndTheMonthRows(): void
    {
        $this->messy();
        $checked = 0;
        $prices = new EnergyPriceService($this->consumption, $this->contracts, new ConversionFactorService($this->settings));
        foreach ($this->svc(SummaryService::class)->build(null, null, self::MESSY_TODAY)['meters'] as $m) {
            $p = $m['price'];
            if (!is_array($p) || $m['contract'] === null || $m['group_contract'] !== null || $m['utility'] === 'wasser') continue;
            if ($p['working_price'] !== null && $m['contract']['working_price_ct'] !== null) {
                self::assertEqualsWithDelta((float)$m['contract']['working_price_ct'] / 100, $p['working_price'], 1e-6, $m['key']);
                $checked++;
            }
            $meter = $this->meters->get($m['utility'], $m['meter_id']);
            $prev = '2026-01';
            foreach ($this->consumption->forMeter($m['utility'], $meter) as $row) {
                if (($row['ym'] ?? '') !== $prev || !isset($row['base_price_eur']) || isset($row['contract_parts'])) continue;
                $sum = 0.0;
                for ($d = new \DateTimeImmutable("$prev-01"); $d->format('Y-m') === $prev; $d = $d->modify('+1 day')) {
                    $sum += (float)$prices->forMeter($m['utility'], $meter, $d->format('Y-m-d'))['base_price_day'];
                }
                self::assertEqualsWithDelta((float)$row['base_price_eur'], $sum, 0.01, "{$m['key']} $prev");
                $checked++;
            }
        }
        self::assertGreaterThan(0, $checked, 'der Haushalt hat Verträge mit Preisen');
    }
}
