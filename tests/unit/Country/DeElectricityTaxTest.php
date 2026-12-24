<?php
declare(strict_types=1);

namespace Energietracker\Tests\Country;

use Energietracker\Country\BaseRules;
use Energietracker\Country\DatedValue;
use Energietracker\Country\De\DeData;
use Energietracker\Country\De\DeRules;
use Energietracker\Country\Registry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (st27, E102) — Stromsteuer 2027 im Länderkern: § 3 StromStG (20,50 €/MWh), befristet 1,00 €/MWh vom 01.01.
 * bis 31.12.2027 (§ 16 Abs. 2 StromStG, BGBl. 2026 I Nr. 393), 2027 mit Pflicht zur Weitergabe (§ 118 Abs. 55 EnWG).
 * Die App rechnet nicht damit; die Regel nennt nur die Tage, an denen sich der Preis eines Stromvertrags ändert.
 */
#[CoversClass(DeRules::class)]
#[CoversClass(BaseRules::class)]
final class DeElectricityTaxTest extends TestCase
{
    public function testTheRatesFollowTheWordingOfTheLaw(): void
    {
        // § 3 StromStG: „Die Steuer beträgt 20,50 Euro für eine Megawattstunde.“ § 16 Abs. 2: „… vom 1. Januar 2027 bis zum
        // 31. Dezember 2027 1,00 Euro für eine Megawattstunde …“
        $at = fn(string $on, string $u = 'strom') => DatedValue::at(DeData::ELECTRICITY_TAX, $on, $u);
        self::assertSame(20.5, $at('2026-12-31'));
        self::assertSame(1.0, $at('2027-01-01'));
        self::assertSame(1.0, $at('2027-12-31'));
        self::assertSame(20.5, $at('2028-01-01'), 'Die Befristung endet am 31.12.2027, danach wieder § 3');
        self::assertNull($at('2027-06-01', 'gas'), 'nur Strom');
        self::assertSame('https://www.recht.bund.de/bgbl/1/2026/393/VO.html', DeData::SOURCES['de.stromstg.16.2']['url']);
        self::assertStringContainsString('BGBl. 2026 I Nr. 393, Art. 15', DeData::SOURCES['de.stromstg.16.2']['norm']);
        self::assertStringContainsString('BGBl. 2026 I Nr. 393', DeData::SOURCES['de.enwg.118.55']['norm']);
        self::assertTrue(DatedValue::at(DeData::ELECTRICITY_TAX_PASS_ON, '2027-01-01', 'strom'));
        self::assertNull(DatedValue::at(DeData::ELECTRICITY_TAX_PASS_ON, '2028-01-01', 'strom'));
    }

    public function testTheTaxFallsOnNewYear2027AndRisesAgainOnNewYear2028(): void
    {
        $de = new DeRules();
        $changes = $de->taxChanges('strom', '2026-01-01', '2028-12-31');
        self::assertSame(['2027-01-01', '2028-01-01'], array_column($changes, 'on'));
        self::assertSame(['tax' => 'electricity_tax', 'on' => '2027-01-01', 'rate_before' => 20.5, 'rate_after' => 1.0, 'unit' => 'EUR/MWh',
            'direction' => 'down', 'source' => 'de.stromstg.16.2', 'pass_on' => ['source' => 'de.enwg.118.55']], $changes[0]);
        self::assertSame(['tax' => 'electricity_tax', 'on' => '2028-01-01', 'rate_before' => 1.0, 'rate_after' => 20.5, 'unit' => 'EUR/MWh',
            'direction' => 'up', 'source' => 'de.stromstg.3', 'pass_on' => null], $changes[1], '2028: keine Pflicht zur Weitergabe, der Vertrag entscheidet');
    }

    public function testOnlyTheDayItselfCountsAndTheRangeIsInclusive(): void
    {
        $de = new DeRules();
        self::assertSame([], $de->taxChanges('strom', '2026-12-31', '2026-12-31'), 'Vortag');
        self::assertCount(1, $de->taxChanges('strom', '2027-01-01', '2027-01-01'), 'der Tag selbst');
        self::assertSame([], $de->taxChanges('strom', '2027-01-02', '2027-12-31'), 'innerhalb von 2027 keine Änderung');
        self::assertSame([], $de->taxChanges('strom', '2027-01-02', '2026-12-01'), 'leerer Zeitraum');
        self::assertSame([], $de->taxChanges('strom', 'kein Datum', '2027-12-31'));
    }

    public function testOtherUtilitiesAndOtherCountriesHaveNone(): void
    {
        foreach (['gas', 'fernwaerme', 'wasser', 'waerme', 'pv_einspeisung'] as $u) {
            self::assertSame([], (new DeRules())->taxChanges($u, '2026-01-01', '2028-12-31'), $u);
        }
        self::assertSame([], Registry::for('AT')->taxChanges('strom', '2026-01-01', '2028-12-31'));
        self::assertSame([], Registry::base()->taxChanges('strom', '2026-01-01', '2028-12-31'));
    }

    /**
     * Der Satz zur Weitergabe nennt seine Norm fest (`dashboard.todo.taxChange.passOn`, „§ 118 Abs. 55 EnWG“), die Oberfläche
     * zeigt ihn bei jedem `pass_on`: Jede Zeile der Pflicht muss also genau diese Quelle tragen, und deren Norm muss passen.
     */
    public function testThePassOnSentenceNamesTheNormOfTheData(): void
    {
        self::assertSame(['de.enwg.118.55'], array_values(array_unique(array_column(DeData::ELECTRICITY_TAX_PASS_ON, 'source'))));
        self::assertStringStartsWith('§ 118 Abs. 55 EnWG', DeData::SOURCES['de.enwg.118.55']['norm']);
        $de = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/public/locales/de.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertStringContainsString('(§ 118 Abs. 55 EnWG)', (string)($de['dashboard']['todo']['taxChange']['passOn'] ?? ''));
    }

    public function testTheCountryCorePageStatesTheRuleInBothLanguages(): void
    {
        $root = dirname(__DIR__, 3);
        foreach (['docs/entwicklung/laenderkern-de.md' => '01.01. bis 31.12.2027', 'docs/en/entwicklung/laenderkern-de.md' => '1 January to 31 December 2027'] as $rel => $span) {
            $md = (string)file_get_contents("$root/$rel");
            self::assertStringContainsString('<!-- doc-claim: electricity-tax-2027 (DeElectricityTaxTest) -->', $md, $rel);
            foreach (['BGBl. 2026 I Nr. 393', '`ELECTRICITY_TAX`', '`ELECTRICITY_TAX_PASS_ON`', '`DeRules::taxChanges()`', $span] as $needle) {
                self::assertStringContainsString($needle, $md, "$rel: $needle");
            }
        }
    }

    public function testTheRuleWorksOnInventedRowsWithoutTheDataOfTheModule(): void
    {
        $rows = [
            ['valid_from' => null, 'valid_to' => '2030-03-31', 'utilities' => ['gas'], 'value' => 5.5, 'source' => 'x.a'],
            ['valid_from' => '2030-04-01', 'valid_to' => null, 'utilities' => ['gas'], 'value' => 5.5, 'source' => 'x.b'],
        ];
        self::assertSame([], DeRules::taxChangesOf('t', 'EUR/MWh', $rows, [], 'gas', '2030-01-01', '2030-12-31'), 'gleicher Satz: keine Änderung');
        $rows[1]['value'] = 7.0;
        $c = DeRules::taxChangesOf('t', 'EUR/MWh', $rows, [], 'gas', '2030-01-01', '2030-12-31');
        self::assertSame(['2030-04-01', 'up', 'x.b', null], [$c[0]['on'], $c[0]['direction'], $c[0]['source'], $c[0]['pass_on']]);
    }
}
