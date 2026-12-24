<?php
declare(strict_types=1);

namespace Energietracker\Tests\Country;

use Energietracker\Config\Countries;
use Energietracker\Country\BaseRules;
use Energietracker\Country\DatedValue;
use Energietracker\Country\De\DeData;
use Energietracker\Country\De\DeRules;
use Energietracker\Country\Registry;
use Energietracker\Services\BenchmarkService;
use Energietracker\Services\Co2CostService;
use Energietracker\Services\ConsumptionService;
use Energietracker\Services\Inbox\Evidence;
use Energietracker\Services\Inbox\InboxSchema;
use Energietracker\Services\MarketPriceService;
use Energietracker\Services\Rights\BillChecks;
use Energietracker\Services\SettingsService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (N1027, Welle 3) — Preise, Steuern, CO₂, Effizienz und deutsche Voreinstellungen im Länderkern. Die alten
 * Namen (Config\Countries, Co2CostService, MarketPriceService, BenchmarkService, Rights\BillChecks, Inbox\Evidence,
 * Inbox\InboxSchema, SettingsService::DEFAULTS) sind Aliase bzw. Fassaden; Werte, Typen und Reihenfolge wie bis v3.14
 * (die Literale unten sind die des Ausgangsstands 22818c7e). Die Prüfsummen hat der Ausgangsstand mit den alten Namen über
 * ein Raster gerechnet (Skript preise-hash.php der Umsetzung P2c); der Test rechnet dasselbe Raster mit dem Länderkern.
 */
#[CoversClass(DeRules::class)]
#[CoversClass(BaseRules::class)]
#[CoversClass(DeData::class)]
final class DeChargesTest extends TestCase
{
    /** sha1 der Ergebnisse am Ausgangsstand (alte Namen vor dem Umzug) */
    private const PINNED = [
        'co2Vat'    => '7f089246c52123e706683c8a61742c2b86157f5a',
        'stage'     => '4691126c46529936850b997cf27a24e68894c554',
        'dhw'       => 'd12e072eeb6784b38583279df80d4c0e8754cec9',
        'certRules' => '070814c7644a610cbb027990f4fb5e6d97c47ede',
    ];

    /**
     * Datierte Listen der Welle 3 → die alten Namen, die als Alias auf ihre erste Zeile zeigen (Regel wie
     * DeDataTest::ALIASES): Bekommt eine Liste eine zweite Zeile, muss der Alias vorher weg und der Aufrufer fragt die
     * Methode mit Datum.
     */
    private const ALIASES = [
        'CO2_BEHG_FACTORS'       => [Countries::class . '::CO2_BEHG_FACTORS'],
        'VAT_STANDARD_PCT'       => [Countries::class . '::CO2_VAT', MarketPriceService::class . '::DEFAULT_VAT_PCT',
                                     BillChecks::class . '::BONUS_NET_FACTOR'],
        'VAT_REDUCED_ENERGY_PCT' => [Countries::class . '::CO2_VAT_REDUCED'],
        'CO2_SPLIT_STAGES'       => [Co2CostService::class . '::CO2KOSTAUFG_STAGES'],
        'MARKET_PRICES'          => [MarketPriceService::class . '::AREA'],
        'GAS_HS_TO_HI'           => [BenchmarkService::class . '::GAS_HS_TO_HI'],
    ];

    private static function constantOf(string $class, string $name): mixed
    {
        return (new \ReflectionClassConstant($class, $name))->getValue();
    }

    public function testTheOldNamesKeepValueTypeAndOrder(): void
    {
        self::assertSame(['gas' => 0.18139, 'heizoel' => 0.2664], Countries::CO2_BEHG_FACTORS);
        self::assertSame(['behg' => 0.19], Countries::CO2_VAT);
        self::assertSame(['behg' => [['from' => '2022-10', 'to' => '2024-03', 'rate' => 0.07, 'utilities' => ['gas', 'fernwaerme']]]],
            Countries::CO2_VAT_REDUCED);
        self::assertSame([[12.0, 0], [17.0, 10], [22.0, 20], [27.0, 30], [32.0, 40], [37.0, 50], [42.0, 60], [47.0, 70], [52.0, 80], [INF, 95]],
            Co2CostService::CO2KOSTAUFG_STAGES);
        self::assertSame(19.0, MarketPriceService::DEFAULT_VAT_PCT);
        self::assertSame(1.19, BillChecks::BONUS_NET_FACTOR);
        self::assertSame([0.0, 5.0, 7.0, 16.0, 19.0], self::constantOf(Evidence::class, 'USUAL_RATES'));
        self::assertSame(['energiesteuer', 'stromsteuer', 'erdgassteuer'], self::constantOf(InboxSchema::class, 'PRICE_PART')['hints']['energy_tax']);
        self::assertSame('DE-LU', MarketPriceService::AREA);
        self::assertSame('https://www.smard.de/app/chart_data/4169/DE/', self::constantOf(MarketPriceService::class, 'SMARD'));
        self::assertSame('4169_DE', self::constantOf(MarketPriceService::class, 'SMARD_SERIES'));
        self::assertSame(0.906, BenchmarkService::GAS_HS_TO_HI);
        self::assertSame(20.0, BenchmarkService::DHW_SURCHARGE);
        self::assertSame([
            'geg2024'   => ['from' => null, 'fuel_basis' => 'hi', 'dhw' => 20.0, 'months' => 36],
            'gmodg2027' => ['from' => '2027-01-01', 'fuel_basis' => 'hs', 'dhw' => 16.0, 'months' => 24],
        ], BenchmarkService::CERT_RULES);
        $d = self::constantOf(SettingsService::class, 'DEFAULTS');
        self::assertSame([182.0, 380.0, 266.0, 36.0, 280.0, 122.0, 60],
            [$d['co2_gas'], $d['co2_strom'], $d['co2_heizoel'], $d['co2_pellets'], $d['co2_fernwaerme'], $d['wasser_personen_referenz'], $d['warmwasser_temp_c']]);
        self::assertSame(['A+' => 30, 'A' => 50, 'B' => 75, 'C' => 100, 'D' => 130, 'E' => 160, 'F' => 200, 'G' => 250], $d['efficiency_class_thresholds']);
        self::assertSame(380.0, Countries::get('DE')['co2_strom']);
        // Bestand bleibt (Lektion 59): die Werte vor ihrer Korrektur stehen weiter wörtlich in SettingsService
        self::assertSame(201.0, SettingsService::LEGACY_DEFAULTS['co2_gas']);
    }

    public function testTheOldNamesAreProjectionsOfTheModule(): void
    {
        self::assertSame(DeData::CO2_BEHG_FACTORS[0]['value'], Countries::CO2_BEHG_FACTORS);
        $vat = DeData::VAT_STANDARD_PCT[0]['value'];
        self::assertSame(['behg' => $vat / 100], Countries::CO2_VAT);
        self::assertSame($vat, MarketPriceService::DEFAULT_VAT_PCT);
        self::assertSame(1 + $vat / 100, BillChecks::BONUS_NET_FACTOR);
        // die ermäßigte Umsatzsteuer in der alten Form (Monate) aus der datierten Liste
        $r = DeData::VAT_REDUCED_ENERGY_PCT[0];
        self::assertSame(['behg' => [['from' => substr($r['valid_from'], 0, 7), 'to' => substr($r['valid_to'], 0, 7),
            'rate' => $r['value'] / 100, 'utilities' => $r['utilities']]]], Countries::CO2_VAT_REDUCED);
        self::assertSame('01', substr($r['valid_from'], 8), 'Monatsweise rechnet nur, was am Monatsersten beginnt');
        self::assertSame($r['valid_to'], date('Y-m-t', (int)strtotime($r['valid_to'])), '… und am Monatsletzten endet');
        self::assertSame(DeData::CO2_SPLIT_STAGES[0]['value'], Co2CostService::CO2KOSTAUFG_STAGES);
        self::assertSame(DeData::VAT_RATES_PCT, self::constantOf(Evidence::class, 'USUAL_RATES'));
        self::assertSame(DeData::ENERGY_TAX_WORDS, self::constantOf(InboxSchema::class, 'PRICE_PART')['hints']['energy_tax']);
        $mp = DeData::MARKET_PRICES[0]['value'];
        self::assertSame($mp['area'], MarketPriceService::AREA);
        self::assertSame("https://www.smard.de/app/chart_data/{$mp['smard_filter']}/{$mp['smard_region']}/", self::constantOf(MarketPriceService::class, 'SMARD'));
        self::assertSame(DeData::GAS_HS_TO_HI[0]['value'], BenchmarkService::GAS_HS_TO_HI);
        self::assertSame(DeData::EFFICIENCY_CERT_RULES, BenchmarkService::CERT_RULES);
        self::assertSame(DeData::EFFICIENCY_CERT_RULES['geg2024']['dhw'], BenchmarkService::DHW_SURCHARGE);
        $d = self::constantOf(SettingsService::class, 'DEFAULTS');
        foreach (DeData::CO2_FACTORS_G_PER_KWH as $u => $g) self::assertSame($g, $d["co2_$u"], "co2_$u");
        self::assertSame(DeData::CO2_STROM_BEFORE_G_PER_KWH, $d['co2_strom']);
        self::assertSame(DeData::WATER_LITRES_PER_PERSON_DAY, $d['wasser_personen_referenz']);
        self::assertSame(DeData::DHW_TEMP_C, $d['warmwasser_temp_c']);
        self::assertSame(DeData::EFFICIENCY_CLASS_THRESHOLDS, $d['efficiency_class_thresholds']);
    }

    public function testAnAliasHoldsOnlyWhileItsListHasOneRow(): void
    {
        foreach (self::ALIASES as $list => $aliases) {
            $rows = constant(DeData::class . '::' . $list);
            foreach ($aliases as $alias) {
                self::assertTrue(count($rows) === 1 || !defined($alias),
                    "DeData::$list hat " . count($rows) . " Zeilen, aber den Alias $alias ohne Datum: erst den Alias entfernen und "
                    . 'die Aufrufer über die Methode mit Datum fragen lassen');
            }
        }
    }

    public function testEveryNewTableHasAHeadAndKnownSources(): void
    {
        $known = fn(string $key): bool => isset(DeData::SOURCES[$key]) || \Energietracker\Config\Rights::rule('DE', $key) !== null;
        foreach (['CO2_BEHG_FACTORS', 'VAT_STANDARD_PCT', 'VAT_REDUCED_ENERGY_PCT', 'VAT_RATES_PCT', 'ENERGY_TAX_WORDS', 'CO2_SPLIT_STAGES',
                  'CO2_SPLIT_REDUCTIONS', 'CO2_CLAIM_MONTHS', 'MARKET_PRICES', 'NEGATIVE_PRICE_RULE', 'GAS_HS_TO_HI', 'EFFICIENCY_CERT_RULES',
                  'EFFICIENCY_CLASS_THRESHOLDS', 'CO2_FACTORS_G_PER_KWH', 'CO2_STROM_BEFORE_G_PER_KWH', 'WATER_LITRES_PER_PERSON_DAY',
                  'DHW_TEMP_C'] as $table) {
            self::assertArrayHasKey($table, DeData::META, "$table ohne Kopf in META");
            $v = constant(DeData::class . '::' . $table);
            if (is_array($v) && array_is_list($v) && is_array($v[0] ?? null) && array_key_exists('valid_from', $v[0])) {
                self::assertSame([], DatedValue::problems($v, \Closure::fromCallable($known)), "DeData::$table");
                foreach ($v as $i => $row) foreach ((array)($row['also'] ?? []) as $s) self::assertTrue($known($s), "DeData::$table Zeile $i: also $s");
            }
        }
        // Gültigkeit nur, wo der Code sie schon kannte (ermäßigte Steuer, Hinweis negative Preise); sonst offen
        self::assertSame('2025-02-25', DeData::NEGATIVE_PRICE_RULE[0]['valid_from']);
        self::assertSame(['2022-10-01', '2024-03-31'], [DeData::VAT_REDUCED_ENERGY_PCT[0]['valid_from'], DeData::VAT_REDUCED_ENERGY_PCT[0]['valid_to']]);
    }

    public function testTheRuleOfTheStartingPointOverAGrid(): void
    {
        $o = [];
        foreach (['behg', 'xx'] as $s) foreach (['gas', 'fernwaerme', 'heizoel', 'pellets', 'strom', 'waerme'] as $u)
            for ($y = 2019; $y <= 2028; $y++) for ($m = 1; $m <= 12; $m++) $o[] = Countries::co2Vat($s, $u, sprintf('%04d-%02d', $y, $m));
        self::assertSame(self::PINNED['co2Vat'], sha1(serialize($o)), 'Umsatzsteuer auf den CO₂-Preis je Monat');
        $o = [];
        foreach ([365, 366, 364, 200, 31, 1, 0] as $days) for ($i = 0; $i <= 1300; $i++) $o[] = Co2CostService::stage($i / 20, $days);
        self::assertSame(self::PINNED['stage'], sha1(serialize($o)), 'Stufen CO2KostAufG');
        $o = [];
        foreach ([0.0, 0.1, 1.0, 2.5, 3.0, 12.345, -1.0] as $m3) foreach ([0, 9.9, 10, 10.1, 40, 55, 60, 60.5, 90] as $t)
            $o[] = ConsumptionService::dhwKwh($m3, (float)$t);
        self::assertSame(self::PINNED['dhw'], sha1(serialize($o)), 'Warmwasser nach HeizkostenV');
        $o = [];
        for ($d = new \DateTimeImmutable('2026-11-01'); $d <= new \DateTimeImmutable('2027-02-28'); $d = $d->modify('+1 day')) {
            $o[] = [BenchmarkService::certRules($d->format('Y-m-d')), BenchmarkService::nextCertRules($d->format('Y-m-d'))];
        }
        self::assertSame(self::PINNED['certRules'], sha1(serialize($o)), 'Regel der energieausweis-nahen Kennzahl');
    }

    public function testTheMethodsWithADate(): void
    {
        $de = new DeRules();
        self::assertSame(19.0, $de->vatPct('gas', '2022-09-30'));
        self::assertSame(7.0, $de->vatPct('gas', '2022-10-01'));
        self::assertSame(7.0, $de->vatPct('fernwaerme', '2024-03-31'));
        self::assertSame(19.0, $de->vatPct('fernwaerme', '2024-04-01'));
        self::assertSame(19.0, $de->vatPct('heizoel', '2023-06-01'), 'Heizöl war nicht ermäßigt');
        self::assertSame(['own_appliances' => 0.95, 'restriction_one' => 0.5, 'restriction_both' => 0.0], $de->co2SplitReductions('2026-01-01'));
        self::assertFalse($de->negativePriceRule('2025-02-24'));
        self::assertTrue($de->negativePriceRule('2025-02-25'));
        self::assertSame('2025-02-28', $de->co2ClaimDue('2024-02-29'), 'v3.15.0 (N4-F1): § 188 Abs. 3 BGB, bis dahin der 01.03.');
        self::assertSame('2027-01-15', $de->co2ClaimDue('2026-01-15'));
        self::assertSame(125.0, $de->dhwKwh(1.0, 60));
        // Land ohne eigenes Modul
        foreach (['AT', 'CH', 'XX', 'de', ''] as $code) {
            $r = Registry::for($code);
            self::assertNull($r->charges()->vatPct('gas', '2023-01-01'), $code);
            self::assertNull($r->charges()->co2SplitReductions('2026-01-01'), $code);
            self::assertFalse($r->charges()->negativePriceRule('2026-01-01'), $code);
            self::assertNull($r->deadlines()->co2ClaimDue('2026-01-15'), $code);
            self::assertSame(125.0, $r->charges()->dhwKwh(1.0, 60), "$code: Rechenwert in jedem Land (Inventar Nr. 45, offen)");
        }
        self::assertSame(0.0, Countries::co2Vat('xx', 'gas', '2023-06'), 'unbekanntes Schema: keine Steuer');
    }
}
