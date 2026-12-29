<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services\Mcp;

use Energietracker\Services\Mcp\Tools\ReadTools;
use Energietracker\Services\Mcp\Tools\WriteTools;
use Energietracker\Services\PvSummaryService;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (F1052, #100; E11, P5-F3) — Ersparnis und Amortisation der PV für die KI: lesend in `get_overview`
 * (`pv_payback`), dieselben Zahlen wie Startseite und Ansicht PV-Erzeugung (PvSummaryService::compute), mit Herkunft.
 * Vorschlagen kann die KI dazu nichts: Keine Art der Vorschläge setzt Anschaffungspreis, Inbetriebnahme oder den Anteil.
 */
#[CoversClass(ReadTools::class)]
final class McpPvPaybackTest extends McpReadTestCase
{
    private function overview(): array
    {
        return $this->callTool('get_overview', [], $this->context('mcp', self::DEMO_TODAY));
    }

    public function testTheBalconySampleNamesSavingsPaybackAndTheAssumedShare(): void
    {
        $this->persona('wohnung-balkonkraftwerk');
        $pb = (new PvSummaryService($this->consumption, $this->settings))->compute()['payback'];
        $out = $this->overview()['pv_payback'] ?? self::fail('pv_payback fehlt');
        self::assertTrue($out['plug_in']);
        self::assertSame('assumed', $out['self_consumption']['source']);
        self::assertSame(['value' => 70.0, 'unit' => '%', 'basis' => 'entered'], $out['self_consumption']['assumed_share']);
        self::assertSame(['value' => 480.0, 'unit' => 'EUR', 'basis' => 'entered'], $out['investment']);
        self::assertSame('2025-04-01', $out['commissioned_on']);
        // dieselbe Zahl wie die Ansicht, Herkunft „angenommen“ (der Eigenverbrauch ist eine Annahme)
        self::assertSame($pb['benefit_to_date_eur'], $out['benefit_since_commissioning']['value']);
        self::assertSame('assumed', $out['benefit_since_commissioning']['basis']);
        self::assertSame($pb['avg_benefit_12m_eur'], $out['benefit_per_year']['value']);
        self::assertSame('assumed', $out['benefit_per_year']['basis'], 'zwölf Monate mit Daten: nicht hochgerechnet');
        self::assertArrayNotHasKey('uncertain', $out['benefit_per_year']);
        self::assertSame(['month' => $pb['break_even_ym'], 'reached' => false, 'projected' => true,
            'years' => ['value' => $pb['years_to_break_even'], 'unit' => 'years', 'basis' => 'estimated', 'derived' => true]], $out['break_even']);
        self::assertArrayNotHasKey('investment_missing', $out);
    }

    public function testWithoutPriceTheOverviewSaysItIsMissingAndWithoutShareThatNothingIsAssumed(): void
    {
        $this->store->write('pv_einspeisung/meters.json', []);
        $this->meters->create('pv_erzeugung', ['name' => 'Balkon', 'installed_on' => '2025-01-01', 'plug_in' => true]);
        $out = $this->overview()['pv_payback'] ?? self::fail('pv_payback fehlt');
        self::assertSame(['plug_in' => true, 'self_consumption' => ['source' => 'missing'], 'investment_missing' => true], $out);
        $this->settings->set(['pv_assumed_self_consumption_pct' => 60]);
        $out = $this->overview()['pv_payback'];
        self::assertSame('assumed', $out['self_consumption']['source']);
        self::assertSame(60.0, $out['self_consumption']['assumed_share']['value']);
    }

    /** Weniger als zwölf Monate seit der Inbetriebnahme: der Nutzen je Jahr ist hochgerechnet und sagt es. */
    public function testFewerThanTwelveMonthsAreAnnualisedAndSayIt(): void
    {
        $this->store->write('pv_einspeisung/meters.json', []);
        $gen = $this->meters->create('pv_erzeugung', ['name' => 'Balkon', 'installed_on' => '2025-01-01', 'plug_in' => true,
            'investment_eur' => '500', 'commissioned_on' => '2025-04-01']);
        $strom = (string)$this->meters->defaultId('strom');
        $rows = [];
        foreach (['2025-04-01' => [0, 0], '2025-05-01' => [50, 150], '2025-06-01' => [100, 300], '2025-07-01' => [150, 450]] as $d => [$g, $s]) {
            $rows['pv_erzeugung'][] = ['id' => "g$d", 'meter_id' => (string)$gen['id'], 'device_id' => $this->meters->get('pv_erzeugung', (string)$gen['id'])['devices'][0]['id'], 'date' => $d, 'counter' => (float)$g];
            $rows['strom'][] = ['id' => "s$d", 'meter_id' => $strom, 'device_id' => $this->meters->get('strom', $strom)['devices'][0]['id'], 'date' => $d, 'counter' => (float)(1000 + $s)];
        }
        foreach ($rows as $u => $list) $this->store->write("$u/readings.json", $list);
        $this->contracts->create('strom', ['meter_id' => $strom, 'provider' => 'Netz', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30.0]]]);
        $this->settings->set(['pv_assumed_self_consumption_pct' => 60]);
        $out = $this->callTool('get_overview', [], $this->context('mcp', '2025-07-02'))['pv_payback'] ?? self::fail('pv_payback fehlt');
        // von Hand: drei Monate × 50 kWh × 60 % × 30 ct = 27 €, aufs Jahr 108 €
        self::assertSame(['value' => 27.0, 'unit' => 'EUR', 'basis' => 'assumed', 'derived' => true], $out['benefit_since_commissioning']);
        self::assertSame(['value' => 108.0, 'unit' => 'EUR', 'basis' => 'estimated', 'uncertain' => ['annualised'], 'derived' => true], $out['benefit_per_year']);
    }

    /**
     * v3.15.1 (#155) — Monate ohne Strompreis zählen nicht als 0 €: Ihre Zahl steht dabei, und die Ersparnis nennt den Grund.
     * Ohne einen einzigen bekannten Monat gibt es keinen Nutzen je Jahr und kein Datum.
     */
    public function testMonthsWithoutAPriceAreCountedAndNamed(): void
    {
        $this->store->write('pv_einspeisung/meters.json', []);
        $gen = (string)$this->meters->create('pv_erzeugung', ['name' => 'Balkon', 'installed_on' => '2025-01-01', 'plug_in' => true,
            'investment_eur' => '700', 'commissioned_on' => '2025-02-01'])['id'];
        $strom = (string)$this->meters->defaultId('strom');
        foreach (['pv_erzeugung' => [$gen, 40], 'strom' => [$strom, 160]] as $u => [$id, $perMonth]) {
            $dev = $this->meters->get($u, $id)['devices'][0]['id'];
            $this->store->write("$u/readings.json", array_map(fn(int $i) => ['id' => "$u$i", 'meter_id' => $id, 'device_id' => $dev,
                'date' => date('Y-m-d', (int)strtotime("2025-02-01 +$i months")), 'counter' => (float)($i * $perMonth)], range(0, 14)));
        }
        $this->settings->set(['pv_assumed_self_consumption_pct' => 75]);
        $pb = fn(): array => $this->callTool('get_overview', [], $this->context('mcp', '2026-04-02'))['pv_payback'] ?? self::fail('pv_payback fehlt');

        $out = $pb();
        self::assertSame(14, $out['months_without_price'], 'kein Vertrag: Februar 2025 bis März 2026');
        self::assertSame(['price_missing'], $out['benefit_since_commissioning']['uncertain'], 'die 0 ist keine Aussage');
        foreach (['benefit_per_year', 'break_even', 'months_without_readings'] as $k) self::assertArrayNotHasKey($k, $out);

        // Vertrag ab 01.11.2025: fünf Monate × 40 kWh × 75 % × 32 ct = 48 €, aufs Jahr 115,20 €. Erfasst sind 14 Monate, bekannt
        // fünf: Der Wert je Jahr bleibt eine Hochrechnung
        $this->contracts->create('strom', ['meter_id' => $strom, 'provider' => 'Netz', 'start' => '2025-11-01',
            'working_prices' => [['from' => '2025-11-01', 'ct_per_kwh' => 32.0]]]);
        $out = $pb();
        self::assertSame(9, $out['months_without_price']);
        self::assertSame([48.0, ['price_missing']], [$out['benefit_since_commissioning']['value'], $out['benefit_since_commissioning']['uncertain']]);
        self::assertSame([115.2, 'estimated', ['annualised']], [$out['benefit_per_year']['value'], $out['benefit_per_year']['basis'], $out['benefit_per_year']['uncertain']]);
    }

    /** Eine Anlage mit Investition, aber ohne Einspeisezähler und ohne Haken: nichts gemessen, nichts angenommen. */
    public function testWithoutFeedInMeterAndWithoutTickNothingIsMeasured(): void
    {
        $this->store->write('pv_einspeisung/meters.json', []);
        $gen = $this->meters->create('pv_erzeugung', ['name' => 'Dach', 'installed_on' => '2025-01-01', 'investment_eur' => '9000',
            'commissioned_on' => '2025-04-01']);
        $dev = $this->meters->get('pv_erzeugung', (string)$gen['id'])['devices'][0]['id'];
        $this->store->write('pv_erzeugung/readings.json', [
            ['id' => 'g1', 'meter_id' => (string)$gen['id'], 'device_id' => $dev, 'date' => '2025-04-01', 'counter' => 0.0],
            ['id' => 'g2', 'meter_id' => (string)$gen['id'], 'device_id' => $dev, 'date' => '2025-06-01', 'counter' => 1500.0],
        ]);
        $out = $this->callTool('get_overview', [], $this->context('mcp', '2025-06-02'))['pv_payback'] ?? self::fail('pv_payback fehlt');
        self::assertFalse($out['plug_in']);
        self::assertSame(['source' => 'missing'], $out['self_consumption']);
        self::assertSame(0.0, $out['benefit_since_commissioning']['value']);
    }

    public function testAPlantWithFeedInMeterIsMeasuredAndOneWithoutInvestmentHasNoBlock(): void
    {
        $this->persona('eigenheim-modern');
        $out = $this->overview()['pv_payback'] ?? self::fail('pv_payback fehlt');
        self::assertFalse($out['plug_in']);
        self::assertSame(['source' => 'measured'], $out['self_consumption']);
        self::assertSame('2023-04-18', $out['commissioned_on']);
        self::assertSame('entered', $out['benefit_since_commissioning']['basis'], 'gemessen × eingetragener Preis');

        $this->persona('mieterin');
        self::assertArrayNotHasKey('pv_payback', $this->overview(), 'ohne Erzeugung kein Block');
    }

    public function testNoProposalTouchesThePlantFields(): void
    {
        foreach (['Tools/WriteTools.php', 'ProposalApplier.php'] as $file) {
            $src = (string)file_get_contents(dirname(__DIR__, 4) . '/src/Services/Mcp/' . $file);
            self::assertNotSame('', $src, $file);
            foreach (['investment_eur', 'commissioned_on', 'plug_in', 'pv_assumed_self_consumption_pct'] as $f) {
                self::assertStringNotContainsString($f, $src, "$f in einem Vorschlag ($file)");
            }
        }
        self::assertTrue(class_exists(WriteTools::class));
    }
}
